<?php

namespace App\Tenancy;

use App\Models\Website;
use Illuminate\Support\Facades\DB;

/** Read-only; DNS/TLS attestations are necessary but not sufficient for cutover. */
final class DomainCutoverPreflight
{
    public function report(int $websiteId, string $origin, ?callable $resolver = null): array
    {
        $result = ['website_id' => $websiteId, 'current_hostname' => null,
            'pending_hostname' => null, 'status' => 'INELIGIBLE', 'activation_enabled' => false];
        if (config('remote.mode')) {
            return $result;
        }
        $site = Website::find($websiteId);
        if (!$site || !$site->active || $site->remote_server_id !== null || !$site->domain_verified_at) {
            return $result;
        }
        $result['current_hostname'] = $site->domain;
        if (!PlatformDomains::managed($site->domain)) {
            return array_replace($result, ['status' => 'MANAGED_FALLBACK_REQUIRED']);
        }
        $pending = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->first();
        if (!$pending) {
            return array_replace($result, ['status' => 'NO_PENDING_REQUEST']);
        }
        $result['pending_hostname'] = $pending->hostname;
        if (DB::table('publisher_domain_aliases')->whereIn('hostname', [$site->domain, $pending->hostname])->exists()) {
            return array_replace($result, ['status' => 'ALIAS_CONFLICT']);
        }
        $tls = app(PendingDomainTlsReadiness::class)->report($websiteId, $origin, $resolver);
        $result['dns_status'] = $tls['status'];
        $result['tls_status'] = $tls['tls_status'];
        if ($tls['hostname'] !== $pending->hostname || $tls['status'] !== 'DNS_READY' || $tls['tls_status'] !== 'TLS_READY') {
            return array_replace($result, ['status' => 'DNS_OR_TLS_NOT_READY']);
        }
        $latest = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->first();
        $current = Website::find($websiteId);
        if (!$latest || !$current || (int) $latest->id !== (int) $pending->id
            || $latest->updated_at !== $pending->updated_at
            || $current->domain !== $site->domain || !$current->active || $current->remote_server_id !== null
            || !$current->domain_verified_at) {
            return array_replace($result, ['status' => 'REQUEST_CHANGED']);
        }
        // Credentials may contain host-specific OAuth and CAPTCHA configuration.
        // Report names only: never include the values of integration secrets.
        $secrets = $current->integration_secrets ?? [];
        $integrations = [];
        foreach (['google', 'facebook'] as $provider) {
            if (!empty($secrets[$provider.'_client_id']) || !empty($secrets[$provider.'_callback'])) {
                $integrations[] = $provider.'_oauth';
            }
        }
        $integrations[] = 'recaptcha';
        $result['integration_review'] = $integrations;
        $result['tls_valid_until'] = $tls['tls_valid_until'];
        $result['remaining_checks'] = [
            'Verify existing fallback host routing and HTTPS.',
            'Promote the new restricted probe route to a full publisher route and verify tenant identity.',
            'Review OAuth callbacks, CAPTCHA, sessions and canonical URLs.',
            'Reserve both hostnames atomically and perform an explicitly authorised transactional switch.',
            'Verify public content and retain a tested rollback path.',
        ];
        return array_replace($result, ['status' => 'PREFLIGHT_READY']);
    }
}
