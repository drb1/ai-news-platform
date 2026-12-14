<?php

namespace App\Tenancy;

use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PendingDomainProbe
{
    public const PATH = '/.well-known/news-platform-domain-probe';

    public function proof(string $host): ?string
    {
        if (config('remote.mode') || !PendingPublisherDomains::validExternalHost($host)) {
            return null;
        }
        $pending = DB::table('pending_publisher_domains')->where('hostname', $host)->first();
        if (!$pending || !$pending->ownership_verified_at || !Carbon::parse($pending->expires_at)->isFuture()) {
            return null;
        }
        $site = Website::find($pending->website_id);
        if (!$site || !$site->active || $site->remote_server_id || $site->domain !== $pending->original_hostname
            || Website::whereRaw('LOWER(domain) = ?', [$host])->exists()) {
            return null;
        }
        // Bind the response to this exact request without returning the TXT token.
        // The digest is an identity marker, not an authentication credential.
        return hash('sha256', 'news-platform-probe-v1|'.$pending->id.'|'.$host.'|'.$pending->verification_token);
    }

    public function plan(int $websiteId, string $origin, ?callable $resolver = null): array
    {
        $host = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->value('hostname');
        $before = $host ? $this->proof($host) : null;
        $report = app(ExternalDomainReadiness::class)->report($websiteId, $origin, $resolver);
        if ($report['status'] !== 'DNS_READY') {
            return $report;
        }
        $after = $host ? $this->proof($host) : null;
        if (!$before || !$after || $report['hostname'] !== $host || !hash_equals($before, $after)) {
            return array_replace($report, ['status' => 'REQUEST_CHANGED']);
        }
        return $report + ['probe_path' => self::PATH, 'expected_proof' => $after];
    }
}
