<?php

namespace App\Tenancy;

use App\Editorial\DomainVerification;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Advisory, read-only DNS preflight. Never grants activation or writes routes. */
final class ExternalDomainReadiness
{
    public static function validOrigin(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    public function report(int $websiteId, string $origin, ?callable $resolver = null): array
    {
        if (!self::validOrigin($origin)) {
            throw new InvalidArgumentException('An explicitly configured public origin IPv4 address is required.');
        }
        $result = ['website_id' => $websiteId, 'hostname' => null, 'status' => 'NO_PENDING_REQUEST'];
        if (config('remote.mode')) {
            return array_replace($result, ['status' => 'REMOTE_INSTALLATION']);
        }
        $pending = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->first();
        if (!$pending) {
            return $result;
        }
        $result['hostname'] = $pending->hostname;
        if ($status = self::pendingBlocker($websiteId, $pending)) {
            return array_replace($result, ['status' => $status]);
        }
        $dns = self::inspectDns($pending->hostname, $pending->verification_token, $origin, $resolver);
        $result = array_replace($result, $dns);
        if ($dns['status'] !== 'DNS_READY') {
            return $result;
        }
        // DNS checks happen outside DB locks. Refuse a changed request or site.
        $current = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->first();
        if (!$current || (int) $current->id !== (int) $pending->id
            || $current->hostname !== $pending->hostname
            || $current->original_hostname !== $pending->original_hostname
            || !hash_equals($pending->verification_token, $current->verification_token)) {
            return array_replace($result, ['status' => 'REQUEST_CHANGED']);
        }
        if ($status = self::pendingBlocker($websiteId, $current)) {
            return array_replace($result, ['status' => $status]);
        }
        return array_replace($result, ['status' => 'DNS_READY']);
    }

    /** Shared DNS policy; no database writes, routing changes or token disclosure. */
    public static function inspectDns(string $host, string $token, string $origin, ?callable $resolver = null): array
    {
        if (!self::validOrigin($origin)) {
            throw new InvalidArgumentException('An explicitly configured public origin IPv4 address is required.');
        }
        if (!PendingPublisherDomains::validExternalHost($host)) {
            return ['status' => 'INVALID_HOSTNAME'];
        }
        $resolver ??= static fn (string $name, int $type) => @dns_get_record($name, $type);
        $ownership = DomainVerification::ownershipStatus($host, $token, $resolver);
        if ($ownership !== 'OWNERSHIP_VERIFIED') {
            return ['status' => $ownership];
        }
        $a = $resolver($host.'.', DNS_A);
        $aaaa = $resolver($host.'.', DNS_AAAA);
        if (!is_array($a) || !is_array($aaaa)) {
            return ['status' => 'DNS_LOOKUP_FAILED'];
        }
        $ipv4 = array_values(array_unique(array_column($a, 'ip')));
        $ipv6 = array_values(array_unique(array_column($aaaa, 'ipv6')));
        sort($ipv4);
        sort($ipv6);
        $result = ['ipv4' => $ipv4, 'ipv6' => $ipv6];
        if (!$ipv4) {
            return $result + ['status' => 'IPV4_MISSING'];
        }
        // Direct IPv4 only. Unexplained AAAA responses (including CNAMEs)
        // require review, preserving the stricter existing www policy.
        if ($aaaa !== []) {
            return $result + ['status' => 'IPV6_REVIEW_REQUIRED'];
        }
        if ($ipv4 !== [$origin]) {
            return $result + ['status' => 'ORIGIN_MISMATCH'];
        }
        return $result + ['status' => 'DNS_READY'];
    }

    /** Shared eligibility rules for a pending DNS request and its restricted proof. */
    public static function pendingBlocker(int $websiteId, object $pending): ?string
    {
        if (config('remote.mode')) {
            return 'REMOTE_INSTALLATION';
        }
        if (!PendingPublisherDomains::validExternalHost($pending->hostname)) {
            return 'INVALID_HOSTNAME';
        }
        if (!Carbon::parse($pending->expires_at)->isFuture()) {
            return 'REQUEST_EXPIRED';
        }
        $site = Website::find($websiteId);
        if (!$site || !$site->active || $site->remote_server_id !== null || $site->domain !== $pending->original_hostname) {
            return 'SITE_CHANGED';
        }
        if (Website::whereRaw('LOWER(domain) = ?', [$pending->hostname])->exists()) {
            return 'HOSTNAME_CONFLICT';
        }
        if (!$pending->ownership_verified_at) {
            return 'OWNERSHIP_NOT_VERIFIED';
        }
        return null;
    }
}
