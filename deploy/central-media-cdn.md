# Central public image CDN — phase 1

Optional dedicated HTTPS media hostname on the central installation only. Existing publisher image routes remain valid. No original objects, editor previews, audio, advertisements, HTML, or platform sessions are served through this host. Dedicated remote publisher servers are not routed through this phase.

## Rollout

1. Pick an unused hostname (for example cdn.drb.codes). Verify it is not assigned to a publisher or other service. Add it to the central app's Dokploy domains, target port 80, and configure valid HTTPS. Set DNS to the central origin. Verify HTTPS without forcing edge caching first.
2. Add CENTRAL_MEDIA_HOST=cdn.drb.codes and NEWS_IMAGE_CDN_TTL=0 to the central deployment environment and redeploy. The application does not configure DNS, certificates or Cloudflare.
3. Run php artisan platform:central-media to inspect hostname, collision status and eligible publishers. Enable one local publisher with php artisan platform:central-media --domain=publisher.example.com --enable. A plain --domain reports status; --disable restores publisher URLs and denies new requests to the CDN for that tenant. Homepage fragment keys include host and policy.
4. Check a published page and a real CDN image URL (browser inspector). Repeat the identical URL, inspect HTTP status, Content-Type, X-News-Image-Cache and absence of Set-Cookie. Confirm wrong tenant/article, draft, unavailable language edition, unreferenced inline asset, and /newsroom return 404 without storage reads. Unknown query parameters and unsupported widths are rejected. Verify logo/watermark, both language editions, srcset, and existing publisher links. Story thumbnails have origin URL fallback; article detail and inline images require the configured CDN to work.
5. Only then proxy the hostname through your CDN, using Full (strict) HTTPS. Set NEWS_IMAGE_CDN_TTL=60 and redeploy if accepting a maximum 60-second edge stale window. Cache rule: exact CDN hostname, GET/HEAD only, /media/ path, full query string in cache key, respect origin Cache-Control, do not override TTL or cache errors. Bypass Cookie, Authorization and Range requests. Disable any stale-on-error/Always Online feature that would serve removed images beyond TTL. Do not cache other paths. No credentials are needed by the application for this foundation.
6. For urgent takedowns or branding changes purge the affected edge URLs (all widths and editions) or the dedicated CDN hostname cache manually. Origin revalidates published state on every cache miss, and managed derivative index invalidation remains active. A disable does not instantly remove previously cached edge responses. Automatic purge and edge statistics are not implemented yet.

## URL format

https://cdn.example.com/media/{website_id}/{article_id}/{ne|en}/featured.webp
https://cdn.example.com/media/{website_id}/{article_id}/{ne|en}/inline/{asset_id}.webp

Optional ?w=320, 640, 960, 1280 if responsive images are enabled. Tenant, article, edition, asset and width remain distinct cache keys. Stable URLs rely on short edge TTL rather than immutable revision URLs. Requests never accept paths or origin URLs from the client. Existing private local/cloud source storage and generated WebP cache are reused. No cross-tenant read, authentication cookies, or signed object storage URLs are required. Dedicated hostname is reserved from future publisher assignment.

Production images are crawlable only for publishers with search indexing enabled; staging returns noindex and disallows crawlers. Keep publisher page canonical URLs, sitemaps and structured data on publisher domains; article image metadata references the configured media host when enabled. Verify the CDN domain in Search Console separately. No database migrations or dependency changes.

## Limitations

Edge configuration, purge API, billing/traffic statistics, UI controls, dedicated server support, branded custom media hostnames and live verification are subsequent steps. Do not enable in production before testing. This host does not replace the media service or storage provider. No automatic purge calls or external accounts are changed.

## Apache authorization forwarding

Use `SetEnvIfNoCase ^Authorization$ "(.+)" HTTP_AUTHORIZATION=$1` in the application virtual host. The old `(.*)` pattern can create an empty authorization server variable on anonymous requests; Laravel's strict header-presence check then returns private/no-store. Keep that application guard intact. After rebuilding the container, test the same media URL through Apache directly without credentials and with a dummy bearer header or cookie. Only the anonymous response should contain `public` and `s-maxage=60` when the configured TTL is 60. Never use real credentials for this test.
