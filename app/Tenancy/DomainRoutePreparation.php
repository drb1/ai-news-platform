<?php

namespace App\Tenancy;

use App\Models\Website;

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
                return hash('sha256', 'news-platform-cutover-canonical-v1|'.$site->id.'|'.$host.'|'.$site->domain_token);
            }
        }
        if (PlatformDomains::managed($host)) {
            return null;
        }
        $pending = app(PendingDomainProbe::class)->proof($host);
        return $pending ? hash('sha256', 'news-platform-cutover-pending-v1|'.$pending) : null;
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
        return $report + ['probe_path' => self::PATH, 'current_proof' => $old, 'pending_proof' => $new];
    }
}
