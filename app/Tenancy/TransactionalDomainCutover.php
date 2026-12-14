<?php

namespace App\Tenancy;

use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Database transition only, called by an explicitly authorised trusted host operator.
 * Full HTTPS route preparation and post-switch validation belong to the host coordinator.
 */
final class TransactionalDomainCutover
{
    public function activate(int $id, string $origin, string $oldProof, string $newProof, ?callable $resolver = null, ?string $cutoverId = null): array
    {
        if ($cutoverId !== null && !Str::isUuid($cutoverId)) {
            throw new RuntimeException('Invalid cutover identity.');
        }
        if (config('remote.mode') || !config('custom-domain-management.cutover_enabled')) {
            throw new RuntimeException('Domain activation is disabled.');
        }
        $pending = DB::table('pending_publisher_domains')->where('website_id', $id)->first();
        $before = Website::find($id);
        $plan = app(DomainRoutePreparation::class)->plan($id, $origin, $resolver);
        if (!$pending || !$before || $plan['status'] !== 'PREFLIGHT_READY'
            || !hash_equals($plan['current_proof'], $oldProof) || !hash_equals($plan['pending_proof'], $newProof)) {
            throw new RuntimeException('Fresh DNS, TLS and matching host proofs required.');
        }
        return DB::transaction(function () use ($id, $origin, $pending, $before, $plan, $oldProof, $newProof, $cutoverId) {
            $site = Website::whereKey($id)->lockForUpdate()->firstOrFail();
            $row = DB::table('pending_publisher_domains')->where('website_id', $id)->lockForUpdate()->first();
            $licence = $site->organisation->licence()->lockForUpdate()->first();
            if (PublisherDomainOperations::importInProgress($id) || !$licence?->isActive() || !$site->active || $site->remote_server_id !== null
                || !$site->domain_verified_at || !PlatformDomains::managed($site->domain)
                || $site->domain !== $before->domain || $site->domain !== $plan['current_hostname']
                || $site->domain_token !== $before->domain_token
                || !$row || (int) $row->id !== (int) $pending->id || $row->hostname !== $plan['pending_hostname']
                || $row->original_hostname !== $site->domain || $row->updated_at !== $pending->updated_at
                || $row->verification_token !== $pending->verification_token
                || !$row->ownership_verified_at || !Carbon::parse($row->expires_at)->isFuture()
                || !$row->tls_verified_at || $row->tls_origin_ipv4 !== $origin
                || Carbon::parse($row->tls_verified_at)->isFuture()
                || !Carbon::parse($row->tls_verified_at)->addMinutes(PendingDomainTlsReadiness::MAX_AGE_MINUTES)->isFuture()
                || DB::table('publisher_domain_aliases')->where('website_id', $id)->exists()) {
                throw new RuntimeException('Publisher or pending request changed; activation refused.');
            }
            $probe = app(DomainRoutePreparation::class);
            if (!hash_equals($oldProof, $probe->proof($site->domain) ?? '')
                || !hash_equals($newProof, $probe->proof($row->hostname) ?? '')) {
                throw new RuntimeException('Host identity changed.');
            }
            $cutover = $cutoverId ?? (string) Str::uuid();
            $old = $site->domain;
            $new = $row->hostname;
            $snapshot = Crypt::encryptString(json_encode([
                'domain_token' => $site->domain_token,
                'domain_verified_at' => $site->getRawOriginal('domain_verified_at'),
                'search_indexing' => $site->search_indexing,
            ], JSON_THROW_ON_ERROR));
            // The derived hostname claim triggers atomically transfer both reservations.
            // No model mass-assignment bypass is exposed to any web request.
            DB::table('pending_publisher_domains')->where('id', $row->id)->delete();
            DB::table('websites')->where('id', $id)->update([
                'domain' => $new, 'domain_token' => $row->verification_token,
                'domain_verified_at' => now(), 'search_indexing' => false, 'updated_at' => now(),
            ]);
            DB::table('publisher_domain_aliases')->insert([
                'website_id' => $id, 'hostname' => $old, 'canonical_hostname' => $new,
                'cutover_id' => $cutover, 'rollback_snapshot' => $snapshot,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['status' => 'ACTIVATED', 'website_id' => $id, 'cutover_id' => $cutover,
                'current_hostname' => $new, 'previous_hostname' => $old];
        }, 3);
    }

    /** Restore the same publisher. Keep the rolled-back external name reserved for operator cleanup. */
    public function rollback(int $id, string $cutover): array
    {
        if (config('remote.mode') || !Str::isUuid($cutover)) {
            throw new RuntimeException('Central installation and exact cutover identity required.');
        }
        return DB::transaction(function () use ($id, $cutover) {
            $site = Website::whereKey($id)->lockForUpdate()->firstOrFail();
            $alias = DB::table('publisher_domain_aliases')->where('website_id', $id)
                ->where('cutover_id', $cutover)->lockForUpdate()->first();
            if (!$alias || !$alias->rollback_snapshot || !$site->active || $site->remote_server_id !== null
                || $site->domain !== $alias->canonical_hostname || !PlatformDomains::managed($alias->hostname)
                || !PendingPublisherDomains::validExternalHost($site->domain)
                || DB::table('pending_publisher_domains')->where('website_id', $id)->exists()) {
                throw new RuntimeException('Active cutover no longer matches; rollback refused.');
            }
            $snapshot = json_decode(Crypt::decryptString($alias->rollback_snapshot), true, 512, JSON_THROW_ON_ERROR);
            $external = $site->domain;
            $old = $alias->hostname;
            // Emergency recovery must not depend on DNS, certificates or alias cleanup.
            // Keep all www claims reserved; redirect/proof endpoints stop immediately.
            DB::table('publisher_domain_aliases')->where('website_id', $id)->whereNotNull('www_state')->update([
                'www_state' => 'disabled', 'www_verified_at' => null, 'www_origin_ipv4' => null, 'updated_at' => now(),
            ]);
            DB::table('publisher_domain_aliases')->where('id', $alias->id)->delete();
            DB::table('websites')->where('id', $id)->update([
                'domain' => $old, 'domain_token' => $snapshot['domain_token'],
                'domain_verified_at' => $snapshot['domain_verified_at'],
                'search_indexing' => $snapshot['search_indexing'] === null ? null : (bool) $snapshot['search_indexing'],
                'updated_at' => now(),
            ]);
            DB::table('publisher_domain_aliases')->insert([
                'website_id' => $id, 'hostname' => $external, 'canonical_hostname' => $old,
                'rolled_back_cutover_id' => $cutover,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['status' => 'ROLLED_BACK', 'website_id' => $id, 'cutover_id' => $cutover,
                'current_hostname' => $old, 'reserved_external_hostname' => $external];
        }, 3);
    }

    /** Trusted host attestation: only call after routing removal and origin verification. */
    public function release(int $id, string $host, string $cutover, string $currentProof): array
    {
        if (config('remote.mode') || !Str::isUuid($cutover)
            || !PendingPublisherDomains::validExternalHost($host)
            || !preg_match('/^[a-f0-9]{64}$/D', $currentProof)) {
            throw new RuntimeException('Exact rollback identity and managed host proof required.');
        }
        return DB::transaction(function () use ($id, $host, $cutover, $currentProof) {
            $site = Website::whereKey($id)->lockForUpdate()->firstOrFail();
            $alias = DB::table('publisher_domain_aliases')->where('website_id', $id)
                ->where('hostname', $host)->where('rolled_back_cutover_id', $cutover)->lockForUpdate()->first();
            if (!$alias || $alias->cutover_id !== null || $alias->rollback_snapshot !== null
                || !$site->active || $site->remote_server_id !== null || !$site->domain_verified_at
                || !PlatformDomains::managed($site->domain) || $site->domain !== $alias->canonical_hostname
                || DB::table('pending_publisher_domains')->where('website_id', $id)->exists()
                || DB::table('websites')->whereRaw('LOWER(domain) = ?', [$host])->exists()
                || !hash_equals($currentProof, app(DomainRoutePreparation::class)->proof($site->domain) ?? '')) {
                throw new RuntimeException('Rollback reservation changed; release refused.');
            }
            $claim = DB::table('publisher_hostname_claims')->where('hostname', $host)->lockForUpdate()->first();
            if (!$claim || $claim->claim_type !== 'alias' || (int) $claim->claim_id !== (int) $alias->id) {
                throw new RuntimeException('Hostname reservation identity changed.');
            }
            // The host coordinator attests removal of BOTH exact routes before release.
            // Retired www rows remain bound to the former external canonical hostname.
            $www = DB::table('publisher_domain_aliases')->where('website_id', $id)
                ->whereNotNull('www_state')->lockForUpdate()->get();
            foreach ($www as $row) {
                if ($row->www_state !== 'disabled' || $row->hostname !== 'www.'.$host
                    || $row->canonical_hostname !== $host || $row->cutover_id !== null
                    || $row->rolled_back_cutover_id !== null || $row->rollback_snapshot !== null) {
                    throw new RuntimeException('Retired www reservation requires review.');
                }
                $wwwClaim = DB::table('publisher_hostname_claims')->where('hostname', $row->hostname)->lockForUpdate()->first();
                if (!$wwwClaim || $wwwClaim->claim_type !== 'alias' || (int) $wwwClaim->claim_id !== (int) $row->id) {
                    throw new RuntimeException('Retired www claim changed.');
                }
                DB::table('publisher_domain_aliases')->where('id', $row->id)->delete();
            }
            DB::table('publisher_domain_aliases')->where('id', $alias->id)->delete();
            return ['status' => 'RELEASED', 'website_id' => $id, 'cutover_id' => $cutover,
                'released_hostname' => $host, 'current_hostname' => $site->domain];
        }, 3);
    }

    public function status(int $id): array
    {
        $site = Website::findOrFail($id);
        $aliases = DB::table('publisher_domain_aliases')->where('website_id', $id)->get([
            'hostname', 'canonical_hostname', 'cutover_id', 'rolled_back_cutover_id', 'www_state', 'www_verified_at',
        ]);
        return ['website_id' => $id, 'current_hostname' => $site->domain,
            'active' => $site->active, 'aliases' => $aliases->all(),
            'activation_enabled' => !config('remote.mode') && (bool) config('custom-domain-management.cutover_enabled')];
    }
}
