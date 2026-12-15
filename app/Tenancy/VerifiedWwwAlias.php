<?php

namespace App\Tenancy;

use App\Models\Website;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Optional www alias of an already activated external canonical hostname. */
final class VerifiedWwwAlias
{
    public const PATH = '/.well-known/news-platform-www-proof';

    private function eligible(Website $site): bool
    {
        return !config('remote.mode') && $site->active && $site->remote_server_id === null
            && $site->domain_verified_at && PendingPublisherDomains::validExternalHost($site->domain)
            && !str_starts_with($site->domain, 'www.')
            && PendingPublisherDomains::validExternalHost('www.'.$site->domain)
            && DB::table('publisher_domain_aliases')->where('website_id', $site->id)
                ->where('canonical_hostname', $site->domain)->whereNotNull('cutover_id')->exists();
    }

    public function request(int $id): object
    {
        return DB::transaction(function () use ($id) {
            $site = Website::whereKey($id)->lockForUpdate()->firstOrFail();
            PublisherDomainOperations::assertIdle($id);
            if (!$this->eligible($site) || !$site->organisation->licence?->isActive()) {
                throw new RuntimeException('An active external cutover and valid licence are required.');
            }
            $host = 'www.'.$site->domain;
            $existing = DB::table('publisher_domain_aliases')->where('website_id', $id)
                ->whereNotNull('www_state')->lockForUpdate()->first();
            if ($existing) {
                if ($existing->hostname !== $host || $existing->canonical_hostname !== $site->domain) {
                    throw new RuntimeException('Existing www alias needs review.');
                }
                return $existing;
            }
            if (DB::table('publisher_hostname_claims')->where('hostname', $host)->exists()) {
                throw new RuntimeException('The www hostname is already reserved.');
            }
            $alias = DB::table('publisher_domain_aliases')->insertGetId([
                'website_id' => $id, 'hostname' => $host, 'canonical_hostname' => $site->domain,
                'www_state' => 'pending', 'www_token' => bin2hex(random_bytes(24)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return DB::table('publisher_domain_aliases')->where('id', $alias)->first();
        }, 3);
    }

    private function row(int $id): ?object
    {
        return DB::table('publisher_domain_aliases')->where('website_id', $id)->whereNotNull('www_state')->first();
    }

    private function validRow(object $alias, Website $site): bool
    {
        return $this->eligible($site) && $alias->hostname === 'www.'.$site->domain
            && $alias->canonical_hostname === $site->domain && $alias->cutover_id === null
            && $alias->rolled_back_cutover_id === null && $alias->rollback_snapshot === null
            && is_string($alias->www_token) && preg_match('/^[a-f0-9]{48}$/D', $alias->www_token);
    }

    public function proof(string $host): ?string
    {
        if (config('remote.mode') || !str_starts_with($host, 'www.') || !PendingPublisherDomains::validExternalHost($host)) {
            return null;
        }
        $alias = DB::table('publisher_domain_aliases')->where('hostname', $host)
            ->whereIn('www_state', ['pending', 'active'])->first();
        $site = $alias ? Website::find($alias->website_id) : null;
        if (!$site || !$this->validRow($alias, $site)) {
            return null;
        }
        return hash('sha256', 'news-platform-www-v1|'.$alias->id.'|'.$host.'|'.$site->id.'|'.$alias->www_token);
    }

    /**
     * Reuse fresh canonical ownership for an ordinary, non-delegated www child.
     * Existing separate TXT challenges remain valid, including delegated www.
     */
    private function dns(Website $site, object $alias, string $origin, ?callable $resolver): array
    {
        $lookup = $resolver ?? static fn (string $name, int $type) => @dns_get_record($name, $type);
        $canonical = ExternalDomainReadiness::inspectDns($site->domain, (string) $site->domain_token, $origin, $resolver);
        if ($canonical['status'] !== 'DNS_READY') {
            return ExternalDomainReadiness::inspectDns($alias->hostname, $alias->www_token, $origin, $resolver);
        }
        // A delegated child is not necessarily controlled by the canonical owner.
        $ns = $lookup($alias->hostname.'.', DNS_NS);
        if (!is_array($ns) || array_filter($ns, fn ($record) => ($record['type'] ?? null) !== 'CNAME' || strtolower(rtrim((string) ($record['target'] ?? ''), '.')) !== $site->domain)) {
            return ExternalDomainReadiness::inspectDns($alias->hostname, $alias->www_token, $origin, $resolver);
        }
        $a = $lookup($alias->hostname.'.', DNS_A);
        $aaaa = $lookup($alias->hostname.'.', DNS_AAAA);
        $cname = $lookup($alias->hostname.'.', DNS_CNAME);
        if (!is_array($a) || !is_array($aaaa) || !is_array($cname)) {
            return ['status'=>'DNS_LOOKUP_FAILED'];
        }
        $exactCname = static fn ($record) => ($record['type'] ?? null) === 'CNAME'
            && strtolower(rtrim((string) ($record['target'] ?? ''), '.')) === $site->domain;
        if ($cname !== []) {
            if (count($cname) !== 1 || !$exactCname($cname[0])) {
                return ['status'=>'ORIGIN_MISMATCH'];
            }
            // The canonical DNS check already verified the target A and AAAA.
            foreach ($a as $record) {
                if (!$exactCname($record) && ($record['ip'] ?? null) !== $origin) {
                    return ['status'=>'ORIGIN_MISMATCH'];
                }
            }
            foreach ($aaaa as $record) {
                if (!$exactCname($record)) {
                    return ['status'=>'ORIGIN_MISMATCH'];
                }
            }
            return ['status'=>'DNS_READY'];
        }
        $ipv4 = array_values(array_unique(array_column($a, 'ip')));
        if ($ipv4 !== [$origin] || $aaaa !== [] || count(array_filter($a, fn ($row) => ($row['ip'] ?? null) !== $origin))) {
            return ['status'=>'ORIGIN_MISMATCH'];
        }
        return ['status'=>'DNS_READY'];
    }

    public function plan(int $id, string $origin, ?callable $resolver = null): array
    {
        if (!ExternalDomainReadiness::validOrigin($origin)) {
            throw new RuntimeException('Verified origin IPv4 required.');
        }
        $site = Website::findOrFail($id);
        $alias = $this->row($id);
        if (!$alias || !$this->validRow($alias, $site) || !$site->organisation->licence?->isActive()
            || !in_array($alias->www_state, ['pending', 'active'], true)) {
            return ['website_id' => $id, 'status' => 'INELIGIBLE'];
        }
        $result = ['website_id' => $id, 'alias_id' => (int) $alias->id, 'hostname' => $alias->hostname,
            'canonical_hostname' => $site->domain, 'state' => $alias->www_state];
        $dns = $this->dns($site, $alias, $origin, $resolver);
        if ($dns['status'] !== 'DNS_READY') {
            // Preserve the existing www command's public status contract.
            $status = in_array($dns['status'], ['IPV4_MISSING', 'IPV6_REVIEW_REQUIRED'], true)
                ? 'ORIGIN_MISMATCH' : $dns['status'];
            return $result + ['status' => $status];
        }
        $latest = $this->row($id);
        $proof = $this->proof($alias->hostname);
        $canonical = app(DomainRoutePreparation::class)->proof($site->domain);
        if (!$latest || $latest->id !== $alias->id || $latest->www_state !== $alias->www_state
            || $latest->www_token !== $alias->www_token || !$proof || !$canonical) {
            return $result + ['status' => 'REQUEST_CHANGED'];
        }
        return $result + ['status' => 'DNS_READY', 'probe_path' => self::PATH,
            'expected_proof' => $proof, 'canonical_proof' => $canonical];
    }

    /** Trusted host attestation only; never expose activation to a web request. */
    public function activate(int $id, string $origin, int $aliasId, string $proof, ?callable $resolver = null): array
    {
        if (!config('custom-domain-management.cutover_enabled')) {
            throw new RuntimeException('Domain activation is disabled.');
        }
        $plan = $this->plan($id, $origin, $resolver);
        if ($plan['status'] !== 'DNS_READY' || $plan['alias_id'] !== $aliasId || !hash_equals($plan['expected_proof'], $proof)) {
            throw new RuntimeException('Fresh DNS and matching alias identity required.');
        }
        return DB::transaction(function () use ($id, $origin, $aliasId, $proof, $plan) {
            $site = Website::whereKey($id)->lockForUpdate()->firstOrFail();
            $row = DB::table('publisher_domain_aliases')->where('website_id', $id)->where('id', $aliasId)->lockForUpdate()->first();
            if (!$row || !$this->validRow($row, $site) || !$site->organisation->licence?->isActive()
                || !in_array($row->www_state, ['pending', 'active'], true)
                || $row->hostname !== $plan['hostname'] || $site->domain !== $plan['canonical_hostname']
                || !hash_equals($proof, $this->proof($row->hostname) ?? '')
                || !hash_equals($plan['canonical_proof'], app(DomainRoutePreparation::class)->proof($site->domain) ?? '')) {
                throw new RuntimeException('Alias changed; activation refused.');
            }
            DB::table('publisher_domain_aliases')->where('id', $aliasId)->update([
                'www_state' => 'active', 'www_verified_at' => now(), 'www_origin_ipv4' => $origin, 'updated_at' => now(),
            ]);
            return ['status' => 'ACTIVE', 'website_id' => $id, 'alias_id' => $aliasId, 'hostname' => $row->hostname,
                'canonical_hostname' => $site->domain];
        }, 3);
    }

    /** Disable redirect first; keep the hostname reserved until the host removes routing. */
    public function disable(int $id, int $aliasId): array
    {
        return DB::transaction(function () use ($id, $aliasId) {
            $site = Website::whereKey($id)->lockForUpdate()->firstOrFail();
            $row = DB::table('publisher_domain_aliases')->where('website_id', $id)->where('id', $aliasId)->lockForUpdate()->first();
            if (!$row || !$this->validRow($row, $site) || !in_array($row->www_state, ['pending', 'active', 'disabled'], true)) {
                throw new RuntimeException('Alias changed; disable refused.');
            }
            DB::table('publisher_domain_aliases')->where('id', $aliasId)->update([
                'www_state' => 'disabled', 'www_verified_at' => null, 'www_origin_ipv4' => null, 'updated_at' => now(),
            ]);
            return ['status' => 'DISABLED', 'website_id' => $id, 'alias_id' => $aliasId, 'hostname' => $row->hostname];
        }, 3);
    }

    /** Called only by the trusted host after confirming its route has been removed. */
    public function release(int $id, int $aliasId, string $host, string $canonicalProof): array
    {
        return DB::transaction(function () use ($id, $aliasId, $host, $canonicalProof) {
            $site = Website::whereKey($id)->lockForUpdate()->firstOrFail();
            $row = DB::table('publisher_domain_aliases')->where('website_id', $id)->where('id', $aliasId)->lockForUpdate()->first();
            if (!$row || !$this->validRow($row, $site) || $row->www_state !== 'disabled' || $row->hostname !== $host
                || !hash_equals(app(DomainRoutePreparation::class)->proof($site->domain) ?? '', $canonicalProof)) {
                throw new RuntimeException('Exact disabled alias and canonical proof required.');
            }
            $claim = DB::table('publisher_hostname_claims')->where('hostname', $host)->lockForUpdate()->first();
            if (!$claim || $claim->claim_type !== 'alias' || (int) $claim->claim_id !== $aliasId) {
                throw new RuntimeException('Alias reservation changed.');
            }
            DB::table('publisher_domain_aliases')->where('id', $aliasId)->delete();
            return ['status' => 'RELEASED', 'website_id' => $id, 'alias_id' => $aliasId, 'hostname' => $host];
        }, 3);
    }

    public function status(int $id): array
    {
        if (config('remote.mode')) {
            throw new RuntimeException('Use the central installation.');
        }
        $site = Website::findOrFail($id);
        $row = $this->row($id);
        return ['website_id' => $id, 'canonical_hostname' => $site->domain,
            'eligible' => $this->eligible($site), 'activation_enabled' => (bool) config('custom-domain-management.cutover_enabled'),
            'canonical_proof' => app(DomainRoutePreparation::class)->proof($site->domain),
            'alias' => $row ? ['alias_id' => (int) $row->id, 'hostname' => $row->hostname,
                'state' => $row->www_state, 'verified_at' => $row->www_verified_at] : null];
    }
}
