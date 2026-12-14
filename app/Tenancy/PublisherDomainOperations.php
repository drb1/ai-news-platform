<?php

namespace App\Tenancy;

use App\Models\PlatformAudit;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Durable approval handoff, not another domain registry. Only a trusted host
 * worker executes the existing coordinators; browser requests never run shell commands.
 */
final class PublisherDomainOperations
{
    public const ACTIONS = ['activate', 'rollback', 'release', 'www_connect', 'www_disconnect', 'www_release'];
    public const BUSY = ['queued', 'running', 'review'];

    public static function assertIdle(int $website): void
    {
        if (Schema::hasTable('publisher_domain_operations')
            && DB::table('publisher_domain_operations')->where('website_id', $website)
                ->whereIn('state', self::BUSY)->exists()) {
            throw ValidationException::withMessages(['domain_operation' => 'Resolve the outstanding domain operation first.']);
        }
    }

    public static function importInProgress(int $website): bool
    {
        return DB::table('wordpress_transfers')->where('website_id', $website)
            ->whereIn('status', ['created', 'preflight', 'awaiting_approval', 'importing'])->exists()
            || DB::table('wordpress_imports')->where('website_id', $website)->whereIn('status', ['ready', 'running'])->exists();
    }

    public function launchStatus(Website $site): array
    {
        $articles = DB::table('articles')->where('website_id', $site->id);
        return [
            'published' => (clone $articles)->where('status', 'published')->where('published_at', '<=', now())->count(),
            'total' => $articles->count(),
            'import_in_progress' => self::importInProgress($site->id),
            'backup' => DB::table('hosting_backup_runs')->where('offsite_verified', true)
                ->latest('captured_at')->first(['captured_at', 'restore_verified_at']),
        ];
    }

    public function indexing(int $website, int $actor, string $host, bool $enabled): void
    {
        DB::transaction(function () use ($website, $actor, $host, $enabled) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            self::assertIdle($website);
            if (config('remote.mode') || !$site->active || $site->remote_server_id !== null
                || $site->domain !== $host || !$site->domain_verified_at
                || ($enabled && (!app()->environment('production') || config('lnn.deployment_role') !== 'production'
                    || !PendingPublisherDomains::validExternalHost($host)
                    || !DB::table('publisher_domain_aliases')->where('website_id', $website)
                        ->where('canonical_hostname', $host)->whereNotNull('cutover_id')->exists()
                    || !DB::table('publisher_domain_operations')->where('website_id', $website)->where('state', 'succeeded')->exists()
                    || self::importInProgress($website)))) {
                throw ValidationException::withMessages(['domain_operation' => 'Indexing requires a verified production publication with completed content import.']);
            }
            $site->update(['search_indexing' => $enabled]);
            $this->audit($actor, $website, 'website.search_indexing_updated', ['hostname' => $host, 'enabled' => $enabled]);
        }, 3);
    }

    /** Read-only display and validation of the exact permissible operation targets. */
    public function targets(Website $site): array
    {
        if (config('remote.mode') || !$site->active || $site->remote_server_id !== null || !$site->domain_verified_at) {
            return [];
        }
        $aliases = DB::table('publisher_domain_aliases')->where('website_id', $site->id)->get();
        $cutover = $aliases->first(fn ($row) => $row->cutover_id !== null
            && $row->canonical_hostname === $site->domain && PlatformDomains::managed($row->hostname));
        $retired = $aliases->first(fn ($row) => $row->rolled_back_cutover_id !== null
            && $row->canonical_hostname === $site->domain && PlatformDomains::managed($site->domain));
        $www = $aliases->first(fn ($row) => $row->www_state !== null);
        $targets = [];
        $forward = config('custom-domain-management.cutover_enabled') && $site->organisation->licence?->isActive()
            && ExternalDomainReadiness::validOrigin((string) config('custom-domain-management.origin_ipv4'));
        if ($forward && PlatformDomains::managed($site->domain) && $aliases->isEmpty() && !self::importInProgress($site->id)) {
            $pending = DB::table('pending_publisher_domains')->where('website_id', $site->id)->first();
            if ($pending && $pending->ownership_verified_at && $pending->original_hostname === $site->domain
                && Carbon::parse($pending->expires_at)->isFuture()
                && PendingPublisherDomains::validExternalHost($pending->hostname)) {
                $targets['activate'] = ['target_id' => (string) $pending->id, 'hostname' => $pending->hostname];
            }
        }
        if ($cutover) {
            $targets['rollback'] = ['target_id' => $cutover->cutover_id, 'hostname' => $site->domain];
            if ($www && $www->hostname === 'www.'.$site->domain && $www->canonical_hostname === $site->domain) {
                if ($forward && in_array($www->www_state, ['pending', 'active'], true)) {
                    $targets['www_connect'] = ['target_id' => (string) $www->id, 'hostname' => $www->hostname];
                }
                if (in_array($www->www_state, ['pending', 'active', 'disabled'], true)) {
                    $targets['www_disconnect'] = ['target_id' => (string) $www->id, 'hostname' => $www->hostname];
                }
                if ($www->www_state === 'disabled') {
                    $targets['www_release'] = ['target_id' => (string) $www->id, 'hostname' => $www->hostname];
                }
            }
        }
        if ($retired) {
            $targets['release'] = ['target_id' => $retired->rolled_back_cutover_id, 'hostname' => $retired->hostname];
        }
        return $targets;
    }

    public function request(int $website, int $actor, string $action, string $target, string $host): object
    {
        return DB::transaction(function () use ($website, $actor, $action, $target, $host) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            self::assertIdle($website);
            $allowed = $this->targets($site)[$action] ?? null;
            if (!$allowed || $allowed['target_id'] !== $target || $allowed['hostname'] !== $host) {
                throw ValidationException::withMessages(['domain_operation' => 'The operation target or readiness changed. Reload and review.']);
            }
            $key = (string) Str::uuid();
            DB::table('publisher_domain_operations')->updateOrInsert(['website_id' => $website], [
                'operation_key' => $key, 'action' => $action, 'target_id' => $target, 'hostname' => $host,
                'canonical_hostname' => $site->domain, 'state' => 'queued', 'requested_by' => $actor,
                'expires_at' => now()->addMinutes(30), 'started_at' => null, 'finished_at' => null,
                'result' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($actor, $website, 'website.domain_operation_requested', [
                'operation_key' => $key, 'action' => $action, 'hostname' => $host, 'target_id' => $target,
            ]);
            return DB::table('publisher_domain_operations')->where('website_id', $website)->first();
        }, 3);
    }

    /** Called only by the root worker through the local artisan CLI. */
    public function claim(): ?array
    {
        if (config('remote.mode')) {
            return null;
        }
        // The single trusted host worker holds its reconciliation lock. An abandoned
        // operation is never replayed automatically; surface it for explicit review.
        DB::table('publisher_domain_operations')->where('state', 'running')
            ->where('started_at', '<', now()->subMinutes(20))->update([
                'state' => 'review', 'result' => 'interrupted', 'finished_at' => now(), 'updated_at' => now(),
            ]);
        $candidate = DB::table('publisher_domain_operations')->where('state', 'queued')->oldest('created_at')->first();
        if (!$candidate) {
            return null;
        }
        return DB::transaction(function () use ($candidate) {
            $site = Website::whereKey($candidate->website_id)->lockForUpdate()->first();
            $row = DB::table('publisher_domain_operations')->where('id', $candidate->id)->lockForUpdate()->first();
            if (!$site || !$row || $row->operation_key !== $candidate->operation_key || $row->state !== 'queued') {
                return null;
            }
            $target = $this->targets($site)[$row->action] ?? null;
            $actor = User::find($row->requested_by);
            if (!$actor || $actor->role !== 'platform_admin' || $actor->suspended_at
                || !Carbon::parse($row->expires_at)->isFuture() || !$target
                || $site->domain !== $row->canonical_hostname
                || $target['target_id'] !== $row->target_id || $target['hostname'] !== $row->hostname) {
                DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                    'state' => 'review', 'result' => 'expired_or_changed', 'finished_at' => now(), 'updated_at' => now(),
                ]);
                return null;
            }
            DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                'state' => 'running', 'started_at' => now(), 'updated_at' => now(),
            ]);
            return ['operation_key' => $row->operation_key, 'website_id' => (int) $row->website_id,
                'action' => $row->action, 'target_id' => $row->target_id, 'hostname' => $row->hostname];
        }, 3);
    }

    public function finish(string $key, string $result): bool
    {
        if (config('remote.mode') || !Str::isUuid($key) || !in_array($result, ['completed', 'verification_failed', 'interrupted'], true)) {
            return false;
        }
        return DB::transaction(function () use ($key, $result) {
            $row = DB::table('publisher_domain_operations')->where('operation_key', $key)->lockForUpdate()->first();
            if (!$row || $row->state !== 'running') {
                return false;
            }
            DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                'state' => $result === 'completed' ? 'succeeded' : 'review', 'result' => $result,
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($row->requested_by, $row->website_id, 'website.domain_operation_finished', [
                'operation_key' => $key, 'action' => $row->action, 'result' => $result,
            ]);
            return true;
        }, 3);
    }

    /** Queued approvals can be cancelled; uncertain running work cannot be replayed from the UI. */
    public function dismiss(int $website, int $actor, string $key): void
    {
        DB::transaction(function () use ($website, $actor, $key) {
            Website::whereKey($website)->lockForUpdate()->firstOrFail();
            $row = DB::table('publisher_domain_operations')->where('website_id', $website)
                ->where('operation_key', $key)->lockForUpdate()->first();
            if (config('remote.mode') || !$row || !in_array($row->state, ['queued', 'review'], true)) {
                throw ValidationException::withMessages(['domain_operation' => 'This operation cannot be dismissed.']);
            }
            DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                'state' => 'dismissed', 'finished_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($actor, $website, 'website.domain_operation_dismissed', ['operation_key' => $key]);
        }, 3);
    }

    private function audit(int $actor, int $website, string $action, array $details): void
    {
        PlatformAudit::create(['user_id' => User::whereKey($actor)->value('id'), 'action' => $action,
            'subject_type' => Website::class, 'subject_id' => $website, 'details' => $details]);
    }
}
