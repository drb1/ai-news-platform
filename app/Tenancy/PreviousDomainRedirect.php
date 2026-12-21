<?php

namespace App\Tenancy;

use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** Only explicitly recorded managed aliases may redirect, and only public read routes. */
final class PreviousDomainRedirect
{
    private const PUBLIC_ROUTES = [
        'home', 'home.en', 'shorts', 'shorts.en', 'category', 'category.en',
        'article', 'article.en', 'article.image', 'article.shareImage', 'article.audio', 'article.inlineImage',
        'legacy', 'legacy.en', 'legacy.ne', 'search', 'search.en',
        'about', 'about.en', 'team', 'team.en', 'contact', 'contact.en',
        'privacy', 'privacy.en', 'terms', 'terms.en',
        'sitemap', 'sitemap.articles', 'sitemap.news', 'robots',
    ];

    public function response(Request $request, string $host): ?RedirectResponse
    {
        if (config('remote.mode')
            || !in_array($request->method(), ['GET', 'HEAD'], true)
            || !in_array($request->route()?->getName(), self::PUBLIC_ROUTES, true)) {
            return null;
        }
        $alias = DB::table('publisher_domain_aliases')->where('hostname', $host)->first();
        if (!$alias || !PendingPublisherDomains::validExternalHost($alias->canonical_hostname)) {
            return null;
        }
        $managed = PlatformDomains::managed($host) && $alias->www_state === null;
        $www = $alias->www_state === 'active' && $alias->www_verified_at
            && $alias->www_origin_ipv4 && $host === 'www.'.$alias->canonical_hostname
            && PendingPublisherDomains::validExternalHost($host);
        if (!$managed && !$www) {
            return null;
        }
        if (Website::whereRaw('LOWER(domain) = ?', [$host])->exists()) {
            return null;
        }
        $site = Website::find($alias->website_id);
        if (!$site || !$site->active || $site->remote_server_id !== null
            || !$site->domain_verified_at || $site->domain !== $alias->canonical_hostname) {
            return null;
        }
        if ($www && !app(VerifiedWwwAlias::class)->proof($host)) {
            return null;
        }
        // Use the database-approved host, never a request-supplied redirect destination.
        // Preserve the encoded public path and query; private routes are excluded above.
        $uri = $request->getRequestUri();
        if (!str_starts_with($uri, '/') || str_starts_with($uri, '//')
            || preg_match('/[\x00-\x1f\x7f\\\\]/', $uri)) {
            return null;
        }
        // Temporary redirect and no cache until an operator confirms a successful cutover.
        return new RedirectResponse('https://'.$site->domain.$uri, 302, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
