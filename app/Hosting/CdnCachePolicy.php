<?php
namespace App\Hosting;

use App\Editorial\CentralMedia;
use App\Models\{CdnSetting,Website};
use Illuminate\Support\Facades\DB;

final class CdnCachePolicy
{
    public const OPTIONS = [0, 60, 300, 900, 3600];

    public static function baseline(): int
    {
        return max(0, min(60, (int) config('lnn.news_image_cdn_ttl', 0)));
    }

    // Longer caching is opt-in, only for validated revisioned URLs.
    // A purge outage can still leave previously cached objects until their TTL.
    public static function news(Website $site, bool $revisioned): int
    {
        $base = self::baseline();
        $profile = $site->publisher_profile ?? [];
        $ttl = $profile['news_cdn_ttl'] ?? $base;
        if (!$base || !is_int($ttl) || !in_array($ttl, self::OPTIONS, true)) return $base;
        if ($ttl <= $base) return $ttl;
        if (!$revisioned || ($profile['versioned_cdn_urls'] ?? false) !== true) return $base;
        try {
            if (!CdnSetting::whereKey(1)->exists()) return $base;
            $prefix = CentralMedia::host().'/media/'.$site->id.'/';
            if (DB::table('cdn_purges')->where('prefix','like',$prefix.'%')->exists()) return $base;
        } catch (\Throwable) {
            return $base;
        }
        return $ttl;
    }
}
