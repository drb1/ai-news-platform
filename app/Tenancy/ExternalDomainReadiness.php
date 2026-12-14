<?php

namespace App\Tenancy;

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
        if ($status = $this->blocker($websiteId, $pending)) {
            return array_replace($result, ['status' => $status]);
        }
        $resolver ??= static fn (string $name, int $type) => @dns_get_record($name, $type);
        $txt = $resolver('_news-platform.'.$pending->hostname.'.', DNS_TXT);
        if (!is_array($txt)) {
            return array_replace($result, ['status' => 'DNS_LOOKUP_FAILED']);
        }
        $matched = false;
        foreach ($txt as $row) {
            if (hash_equals('news-platform='.$pending->verification_token, (string) ($row['txt'] ?? ''))) {
                $matched = true;
                break;
            }
        }
        if (!$matched) {
            return array_replace($result, ['status' => 'OWNERSHIP_TXT_MISSING']);
        }
        $a = $resolver($pending->hostname.'.', DNS_A);
        $aaaa = $resolver($pending->hostname.'.', DNS_AAAA);
        if (!is_array($a) || !is_array($aaaa)) {
            return array_replace($result, ['status' => 'DNS_LOOKUP_FAILED']);
        }
        $ipv4 = array_values(array_unique(array_column($a, 'ip')));
        $ipv6 = array_values(array_unique(array_column($aaaa, 'ipv6')));
        sort($ipv4);
        sort($ipv6);
        $result['ipv4'] = $ipv4;
        $result['ipv6'] = $ipv6;
        if (!$ipv4) {
            return array_replace($result, ['status' => 'IPV4_MISSING']);
        }
        if ($ipv6) {
            return array_replace($result, ['status' => 'IPV6_REVIEW_REQUIRED']);
        }
        if ($ipv4 !== [$origin]) {
            return array_replace($result, ['status' => 'ORIGIN_MISMATCH']);
        }
        // DNS checks happen outside DB locks. Refuse a changed request or site.
        $current = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->first();
        if (!$current || (int) $current->id !== (int) $pending->id
            || $current->hostname !== $pending->hostname
            || $current->original_hostname !== $pending->original_hostname
            || !hash_equals($pending->verification_token, $current->verification_token)) {
            return array_replace($result, ['status' => 'REQUEST_CHANGED']);
        }
        if ($status = $this->blocker($websiteId, $current)) {
            return array_replace($result, ['status' => $status]);
        }
        return array_replace($result, ['status' => 'DNS_READY']);
    }

    private function blocker(int $websiteId, object $pending): ?string
    {
        if (!PendingPublisherDomains::validExternalHost($pending->hostname)) {
            return 'INVALID_HOSTNAME';
        }
        if (!Carbon::parse($pending->expires_at)->isFuture()) {
            return 'REQUEST_EXPIRED';
        }
        $site = Website::find($websiteId);
        if (!$site || !$site->active || $site->remote_server_id || $site->domain !== $pending->original_hostname) {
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
