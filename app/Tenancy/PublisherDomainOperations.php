<?php

namespace App\Tenancy;

use App\Models\PlatformAudit;
use App\Models\CustomerAccount;
use App\Commercial\CustomerAccess;
use App\Commercial\CustomerSecurity;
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
    public const BUSY = ['waiting_dns', 'queued', 'running', 'review'];

    public static function assertIdle(int $website, bool $allowWaitingForDns = false): void
    {
        if (Schema::hasTable('publisher_domain_operations')
            && DB::table('publisher_domain_operations')->where('website_id', $website)
                ->whereIn('state', $allowWaitingForDns ? ['queued', 'running', 'review'] : self::BUSY)->exists()) {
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

    public function indexing(int $website, int $actor, string $host, bool $enabled, string $kind = 'platform'): void
    {
        DB::transaction(function () use ($website, $actor, $host, $enabled, $kind) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            $this->requireActor($actor, $kind, $site);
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
            $this->audit($actor, $website, 'website.search_indexing_updated', ['hostname' => $host, 'enabled' => $enabled], $kind);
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

    private function actorVersion(int $actor, string $kind, Website $site): ?int
    {
        if ($kind === 'platform') {
            $user = User::find($actor);
            return $user && $user->role === 'platform_admin' && !$user->suspended_at ? (int) $user->session_version : null;
        }
        if ($kind !== 'customer') {
            return null;
        }
        $account = CustomerAccount::find($actor);
        if (!$account || !$account->active || $account->setup_hash !== null || !CustomerSecurity::verified($account)
            || !app(CustomerAccess::class)->sites($actor)->where('id', $site->id)->exists()) {
            return null;
        }
        return (int) $account->session_version;
    }

    private function requireActor(int $actor, string $kind, Website $site): int
    {
        $version = $this->actorVersion($actor, $kind, $site);
        if ($version === null) {
            throw ValidationException::withMessages(['domain_operation' => 'Your account cannot manage this publisher.']);
        }
        return $version;
    }

    /** One consent at connection time. The existing host worker waits for DNS and TLS. */
    public function connect(int $website, int $actor, string $kind, string $hostname): object
    {
        return DB::transaction(function () use ($website, $actor, $kind, $hostname) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            $version = $this->requireActor($actor, $kind, $site);
            self::assertIdle($website);
            if (config('remote.mode') || !config('custom-domain-management.cutover_enabled')
                || !ExternalDomainReadiness::validOrigin((string) config('custom-domain-management.origin_ipv4'))
                || !$site->active || $site->remote_server_id !== null || !$site->domain_verified_at
                || !PlatformDomains::managed($site->domain) || !$site->organisation->licence?->isActive()
                || self::importInProgress($website)) {
                throw ValidationException::withMessages(['domain_operation' => 'Custom domain connection is unavailable until the website, plan and imports are ready.']);
            }
            $pending = app(PendingPublisherDomains::class)->request($website, $hostname);
            return $this->storeApproval($site, $actor, $kind, $version, 'activate', (string) $pending->id,
                $pending->hostname, 'waiting_dns', Carbon::parse($pending->expires_at));
        }, 3);
    }

    /** Request a fresh host check, without changing consent, DNS proof or operation state. */
    public function refreshConnection(int $website, int $actor, string $kind, int $requestId): bool
    {
        return DB::transaction(function () use ($website, $actor, $kind, $requestId) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            $this->requireActor($actor, $kind, $site);
            $operation = DB::table('publisher_domain_operations')->where('website_id', $website)->lockForUpdate()->first();
            $pending = DB::table('pending_publisher_domains')->where('website_id', $website)->lockForUpdate()->first();
            if (config('remote.mode') || !config('custom-domain-management.cutover_enabled')
                || !$site->active || $site->remote_server_id !== null || !$pending || (int) $pending->id !== $requestId
                || !$operation || $operation->state !== 'waiting_dns' || $operation->action !== 'activate'
                || $operation->target_id !== (string) $requestId || $operation->hostname !== $pending->hostname
                || $operation->canonical_hostname !== $site->domain || $pending->original_hostname !== $site->domain
                || !Carbon::parse($pending->expires_at)->isFuture() || !Carbon::parse($operation->expires_at)->isFuture()) {
                throw ValidationException::withMessages(['domain_operation' => 'This connection is no longer waiting for DNS. Refresh the page to see its current status.']);
            }
            if ($pending->refresh_requested_at && Carbon::parse($pending->refresh_requested_at)->addMinutes(2)->isFuture()) {
                return false;
            }
            DB::table('pending_publisher_domains')->where('id', $requestId)->update(['refresh_requested_at' => now()]);
            $this->audit($actor, $website, 'website.domain_refresh_requested', ['request_id' => $requestId], $kind);
            return true;
        }, 3);
    }

    public function cancelConnection(int $website, int $actor, string $kind, int $requestId): void
    {
        DB::transaction(function () use ($website, $actor, $kind, $requestId) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            $this->requireActor($actor, $kind, $site);
            $row = DB::table('publisher_domain_operations')->where('website_id', $website)->lockForUpdate()->first();
            if ($row && in_array($row->state, self::BUSY, true)) {
                if (!($row->state === 'waiting_dns' || ($row->state === 'review' && $row->started_at === null))
                    || $row->action !== 'activate' || $row->target_id !== (string) $requestId) {
                    throw ValidationException::withMessages(['domain_operation' => 'This operation has started or needs review.']);
                }
                DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                    'state' => 'dismissed', 'result' => 'cancelled', 'finished_at' => now(), 'updated_at' => now(),
                ]);
            }
            if (!app(PendingPublisherDomains::class)->cancel($website, $requestId)) {
                throw ValidationException::withMessages(['domain_operation' => 'The pending connection changed. Reload before cancelling.']);
            }
            $this->audit($actor, $website, 'website.domain_connection_cancelled', ['request_id' => $requestId], $kind);
        }, 3);
    }

    public function request(int $website, int $actor, string $action, string $target, string $host, string $kind = 'platform'): object
    {
        return DB::transaction(function () use ($website, $actor, $action, $target, $host, $kind) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            $version = $this->requireActor($actor, $kind, $site);
            self::assertIdle($website);
            $allowed = $this->targets($site)[$action] ?? null;
            if (!$allowed || $allowed['target_id'] !== $target || $allowed['hostname'] !== $host) {
                throw ValidationException::withMessages(['domain_operation' => 'The operation target or readiness changed. Reload and review.']);
            }
            return $this->storeApproval($site, $actor, $kind, $version, $action, $target, $host, 'queued', now()->addMinutes(30));
        }, 3);
    }

    private function storeApproval(Website $site, int $actor, string $kind, int $version, string $action,
        string $target, string $host, string $state, Carbon $expires): object
    {
        $key = (string) Str::uuid();
        DB::table('publisher_domain_operations')->updateOrInsert(['website_id' => $site->id], [
            'operation_key' => $key, 'action' => $action, 'target_id' => $target, 'hostname' => $host,
            'canonical_hostname' => $site->domain, 'state' => $state, 'requested_by' => $actor,
            'actor_kind' => $kind, 'actor_version' => $version,
            'expires_at' => $expires, 'started_at' => null, 'finished_at' => null,
            'result' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($actor, $site->id, 'website.domain_operation_requested', [
            'operation_key' => $key, 'action' => $action, 'hostname' => $host, 'target_id' => $target,
        ], $kind);
        return DB::table('publisher_domain_operations')->where('website_id', $site->id)->first();
    }

    private function freshTls(object $pending): bool
    {
        if (!$pending->tls_verified_at || $pending->tls_origin_ipv4 !== config('custom-domain-management.origin_ipv4')) {
            return false;
        }
        $stamp = Carbon::parse($pending->tls_verified_at);
        return !$stamp->isFuture() && $stamp->copy()->addMinutes(PendingDomainTlsReadiness::MAX_AGE_MINUTES)->isFuture();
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
        // Waiting approvals never block the existing DNS/ACME reconciliation loop.
        // Claim only when a recent host attestation exists (or the approval expired).
        $candidate = DB::table('publisher_domain_operations as op')->where(function ($query) {
            $query->where('op.state', 'queued')->orWhere(function ($waiting) {
                $waiting->where('op.state', 'waiting_dns')->where(function ($ready) {
                    $ready->where('op.expires_at', '<=', now())->orWhereExists(function ($pending) {
                        $pending->selectRaw('1')->from('pending_publisher_domains as p')
                            ->whereColumn('p.website_id', 'op.website_id')->whereColumn('p.hostname', 'op.hostname')
                            ->whereNotNull('p.ownership_verified_at')->where('p.tls_origin_ipv4', config('custom-domain-management.origin_ipv4'))
                            ->whereColumn('p.tls_verified_at', '>', 'op.updated_at')
                            ->where('p.tls_verified_at', '>', now()->subMinutes(PendingDomainTlsReadiness::MAX_AGE_MINUTES))
                            ->where('p.tls_verified_at', '<=', now());
                    });
                });
            });
        })->orderBy('op.created_at')->first();
        if (!$candidate) {
            return null;
        }
        return DB::transaction(function () use ($candidate) {
            $site = Website::whereKey($candidate->website_id)->lockForUpdate()->first();
            $row = DB::table('publisher_domain_operations')->where('id', $candidate->id)->lockForUpdate()->first();
            if (!$site || !$row || $row->operation_key !== $candidate->operation_key || !in_array($row->state, ['queued', 'waiting_dns'], true)) {
                return null;
            }
            $target = $this->targets($site)[$row->action] ?? null;
            $version = $this->actorVersion((int) $row->requested_by, $row->actor_kind, $site);
            if ($version === null || ($row->actor_version !== null && (int) $row->actor_version !== $version)
                || !Carbon::parse($row->expires_at)->isFuture() || !$target
                || $site->domain !== $row->canonical_hostname
                || $target['target_id'] !== $row->target_id || $target['hostname'] !== $row->hostname) {
                DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                    'state' => 'review', 'result' => 'expired_or_changed', 'finished_at' => now(), 'updated_at' => now(),
                ]);
                return null;
            }
            if ($row->state === 'waiting_dns') {
                $pending = DB::table('pending_publisher_domains')->where('website_id', $site->id)->first();
                if (!$pending || (string) $pending->id !== $row->target_id || !$this->freshTls($pending)) {
                    return null;
                }
            }
            DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                'state' => 'running', 'started_at' => now(), 'updated_at' => now(),
                'result' => $row->state === 'waiting_dns' ? 'automatic_dns' : null,
            ]);
            return ['operation_key' => $row->operation_key, 'website_id' => (int) $row->website_id,
                'action' => $row->action, 'target_id' => $row->target_id, 'hostname' => $row->hostname,
                'automatic' => $row->state === 'waiting_dns'];
        }, 3);
    }

    public function finish(string $key, string $result): bool
    {
        if (config('remote.mode') || !Str::isUuid($key) || !in_array($result, ['completed', 'verification_failed', 'interrupted', 'retry_dns'], true)) {
            return false;
        }
        return DB::transaction(function () use ($key, $result) {
            $row = DB::table('publisher_domain_operations')->where('operation_key', $key)->lockForUpdate()->first();
            if (!$row || $row->state !== 'running') {
                return false;
            }
            if ($result === 'retry_dns' && $row->result === 'automatic_dns' && $row->action === 'activate'
                && Carbon::parse($row->expires_at)->isFuture()) {
                DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                    'state' => 'waiting_dns', 'started_at' => null, 'result' => 'dns_retry_pending', 'updated_at' => now(),
                ]);
                DB::table('pending_publisher_domains')->where('website_id', $row->website_id)
                    ->where('id', (int) $row->target_id)->update([
                        'last_check_status' => 'ACTIVATION_RECHECK_FAILED', 'last_checked_at' => now(),
                    ]);
                return true;
            }
            DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                'state' => $result === 'completed' ? 'succeeded' : 'review', 'result' => $result,
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($row->requested_by, $row->website_id, 'website.domain_operation_finished', [
                'operation_key' => $key, 'action' => $row->action, 'result' => $result,
            ], $row->actor_kind);
            return true;
        }, 3);
    }

    /** Queued approvals can be cancelled; uncertain running work cannot be replayed from the UI. */
    public function dismiss(int $website, int $actor, string $key, string $kind = 'platform'): void
    {
        DB::transaction(function () use ($website, $actor, $key, $kind) {
            $site = Website::whereKey($website)->lockForUpdate()->firstOrFail();
            $this->requireActor($actor, $kind, $site);
            $row = DB::table('publisher_domain_operations')->where('website_id', $website)
                ->where('operation_key', $key)->lockForUpdate()->first();
            if (config('remote.mode') || !$row || !in_array($row->state, ['queued', 'review'], true)
                || ($kind === 'customer' && $row->state === 'review' && $row->started_at !== null)) {
                throw ValidationException::withMessages(['domain_operation' => 'This operation cannot be dismissed.']);
            }
            DB::table('publisher_domain_operations')->where('id', $row->id)->update([
                'state' => 'dismissed', 'finished_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($actor, $website, 'website.domain_operation_dismissed', ['operation_key' => $key], $kind);
        }, 3);
    }

    private function audit(int $actor, int $website, string $action, array $details, string $kind = 'platform'): void
    {
        PlatformAudit::create(['user_id' => $kind === 'platform' ? User::whereKey($actor)->value('id') : null, 'action' => $action,
            'subject_type' => Website::class, 'subject_id' => $website,
            'details' => $details + ['actor_kind' => $kind, 'actor_id' => $actor]]);
    }
}
