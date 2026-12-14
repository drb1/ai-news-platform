<?php

namespace App\Tenancy;

use App\Models\Website;
use Illuminate\Support\Facades\DB;

final class DomainRoutePreparation
{
    public const PATH = '/.well-known/news-platform-cutover-proof';

    public function proof(string $host): ?string
    {
        if (config('remote.mode')) {
            return null;
        }
        if (PlatformDomains::managed($host) || PendingPublisherDomains::validExternalHost($host)) {
            $site = Website::where('domain', $host)->whereNull('remote_server_id')
                ->where('active', true)->whereNotNull('domain_verified_at')->first();
            if ($site) {
                return self::canonicalMarker((int) $site->id, $host, $site->domain_token);
            }
        }
        if (PlatformDomains::managed($host)) {
            return null;
        }
        $pending = app(PendingDomainProbe::class)->proof($host);
        return $pending ? self::pendingMarker($pending) : null;
    }

    private static function canonicalMarker(int $id, string $host, ?string $token): string
    {
        return hash('sha256', 'news-platform-cutover-canonical-v1|'.$id.'|'.$host.'|'.$token);
    }

    private static function pendingMarker(string $proof): string
    {
        return hash('sha256', 'news-platform-cutover-pending-v1|'.$proof);
    }

    public function plan(int $id, string $origin, ?callable $resolver = null): array
    {
        $report = app(DomainCutoverPreflight::class)->report($id, $origin, $resolver);
        if ($report['status'] !== 'PREFLIGHT_READY') {
            return $report;
        }
        $old = $this->proof($report['current_hostname']);
        $new = $this->proof($report['pending_hostname']);
        if (!$old || !$new) {
            return array_replace($report, ['status' => 'REQUEST_CHANGED']);
        }
        $row = DB::table('pending_publisher_domains')->where('website_id', $id)->first();
        if (!$row || $row->hostname !== $report['pending_hostname'] || $row->original_hostname !== $report['current_hostname']
            || !hash_equals($new, self::pendingMarker(PendingDomainProbe::marker($row)))) {
            return array_replace($report, ['status' => 'REQUEST_CHANGED']);
        }
        return $report + ['probe_path' => self::PATH, 'current_proof' => $old, 'pending_proof' => $new,
            'request_id' => (int) $row->id,
            'expected_canonical_proof' => self::canonicalMarker($id, $row->hostname, $row->verification_token)];
    }
}
