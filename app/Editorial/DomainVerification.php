<?php

namespace App\Editorial;

use App\Models\Website;
use App\Tenancy\PlatformDomains;

final class DomainVerification
{
    /** Read-only TXT ownership check shared by canonical domains, pending domains and www aliases. */
    public static function ownershipStatus(string $host, string $token, ?callable $resolver = null): string
    {
        if (!PlatformDomains::validHost($host) || strlen($host) > 238 || $token === '') {
            return 'OWNERSHIP_TXT_MISSING';
        }
        $resolver ??= static fn (string $name, int $type) => @dns_get_record($name, $type);
        $rows = $resolver('_news-platform.'.$host.'.', DNS_TXT);
        if (!is_array($rows)) {
            return 'DNS_LOOKUP_FAILED';
        }
        foreach ($rows as $row) {
            if (is_array($row) && is_string($row['txt'] ?? null)
                && hash_equals('news-platform='.$token, $row['txt'])) {
                return 'OWNERSHIP_VERIFIED';
            }
        }
        return 'OWNERSHIP_TXT_MISSING';
    }

    public function verify(Website $site): bool
    {
        if (!$site->domain_token || self::ownershipStatus($site->domain, $site->domain_token) !== 'OWNERSHIP_VERIFIED') {
            return false;
        }
        $site->forceFill(['domain_verified_at' => now()])->save();
        return true;
    }
}
