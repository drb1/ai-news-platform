<?php

namespace App\Tenancy;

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
        if (!$pending || ExternalDomainReadiness::pendingBlocker((int) $pending->website_id, $pending) !== null) {
            return null;
        }
        return self::marker($pending);
    }

    /** Exact existing request digest; an identity marker, not authentication. */
    public static function marker(object $pending): string
    {
        return hash('sha256', 'news-platform-probe-v1|'.$pending->id.'|'.$pending->hostname.'|'.$pending->verification_token);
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
