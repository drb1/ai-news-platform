<?php

namespace App\Tenancy;

use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records an operator-only host probe attestation, not a public API.
 * The trusted host must have independently checked HTTPS and the exact probe body.
 * Readiness is advisory; a future cutover must repeat the checks under its own lock.
 */
final class PendingDomainTlsReadiness
{
    public const MAX_AGE_MINUTES = 10;

    public function record(int $id, string $origin, string $proof, ?callable $resolver = null): bool
    {
        if (config('remote.mode') || !ExternalDomainReadiness::validOrigin($origin)
            || !preg_match('/^[a-f0-9]{64}$/D', $proof)) {
            return false;
        }
        $snapshot = DB::table('pending_publisher_domains')->where('website_id', $id)->first();
        if (!$snapshot) {
            return false;
        }
        $probe = app(PendingDomainProbe::class);
        $plan = $probe->plan($id, $origin, $resolver);
        if ($plan['status'] !== 'DNS_READY' || !hash_equals($plan['expected_proof'], $proof)) {
            return false;
        }
        return DB::transaction(function () use ($id, $origin, $proof, $snapshot, $probe) {
            $site = Website::whereKey($id)->lockForUpdate()->first();
            $row = DB::table('pending_publisher_domains')->where('website_id', $id)->lockForUpdate()->first();
            if (!$site || !$row || (int) $row->id !== (int) $snapshot->id
                || $row->hostname !== $snapshot->hostname
                || $row->ownership_verified_at !== $snapshot->ownership_verified_at
                || $row->updated_at !== $snapshot->updated_at
                || $site->domain !== $row->original_hostname
                || $site->remote_server_id || !$site->active
                || !($current = $probe->proof($row->hostname))
                || !hash_equals($current, $proof)) {
                return false;
            }
            DB::table('pending_publisher_domains')->where('id', $row->id)->update([
                'tls_verified_at' => now(),
                'tls_origin_ipv4' => $origin,
                'updated_at' => now(),
            ]);
            return true;
        }, 3);
    }

    public function clear(int $id): bool
    {
        if (config('remote.mode')) {
            return false;
        }
        return DB::transaction(function () use ($id) {
            Website::whereKey($id)->lockForUpdate()->first();
            $row = DB::table('pending_publisher_domains')->where('website_id', $id)->lockForUpdate()->first();
            if ($row) {
                DB::table('pending_publisher_domains')->where('id', $row->id)->update([
                    'tls_verified_at' => null,
                    'tls_origin_ipv4' => null,
                    'updated_at' => now(),
                ]);
            }
            return true;
        }, 3);
    }

    public function report(int $id, string $origin, ?callable $resolver = null): array
    {
        $snapshot = DB::table('pending_publisher_domains')->where('website_id', $id)->first();
        $report = app(ExternalDomainReadiness::class)->report($id, $origin, $resolver);
        $report['tls_status'] = 'DNS_NOT_READY';
        if ($report['status'] !== 'DNS_READY') {
            return $report;
        }
        $row = DB::table('pending_publisher_domains')->where('website_id', $id)->first();
        if (!$row || !$snapshot || (int) $row->id !== (int) $snapshot->id
            || $row->hostname !== $report['hostname']
            || $row->updated_at !== $snapshot->updated_at) {
            $report['tls_status'] = 'REQUEST_CHANGED';
            return $report;
        }
        if (!$row->tls_verified_at || $row->tls_origin_ipv4 !== $origin) {
            $report['tls_status'] = 'TLS_PENDING';
            return $report;
        }
        $verified = Carbon::parse($row->tls_verified_at);
        $report['tls_verified_at'] = $verified->toIso8601String();
        $report['tls_valid_until'] = $verified->copy()->addMinutes(self::MAX_AGE_MINUTES)->toIso8601String();
        $report['tls_status'] = !$verified->isFuture()
            && $verified->copy()->addMinutes(self::MAX_AGE_MINUTES)->isFuture()
            ? 'TLS_READY' : 'TLS_STALE';
        return $report;
    }
}
