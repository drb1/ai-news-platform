# Public image delivery

The public featured and inline image endpoints continue to resolve the active publisher, published article and authorized media reference before reading any cached file. Originals stay private on the selected local or object-storage disk. The generated watermarked WebP remains in the existing private sites/{id}/watermarked directory.

## Origin cache (enabled by default)

A persistent local index under storage/app/private/news-image-index points to valid derivatives by tenant, source, logo, renderer and width. Remote identities use the managed mutation revision; local files use size and modification time. A fresh hit needs no remote HEAD or GET for either source or logo. A cold or expired entry performs the original bounded read and content-hash watermark generation. A per-index lock bounds duplicate work. Managed remote writes and deletes update the revision, including when a write fails. The index uses the persistent private storage mount, not the framework cache. Do not share this directory between unrelated deployments. All app replicas must share the same private volume for managed mutation invalidation.

Settings (optional):
- NEWS_IMAGE_ORIGIN_TTL=21600 (six hours, 0 disables the index, maximum 86400).
- NEWS_IMAGE_RETENTION_DAYS=30 (7–365 days since a derivative was last used; daily cleanup at 03:50 scheduler time).
- NEWS_IMAGE_CDN_TTL=0 (disabled by default, maximum 60 seconds).

Fresh indexed files remain usable during object-storage outages while the article remains public. Expired entries revalidate against the source; there is no indefinite stale serving. Out-of-band replacement/deletion in a bucket or a second deployment bypasses managed revision tracking, so a cached image may survive up to the configured origin TTL. Use the application for updates, or disable the index and purge its pointers during maintenance if originals are changed externally. Never expose the private storage directory via a web server alias. The index does not cache failures. Public storage exceptions are reported as HTTP 503 with a retry header, not a raw provider error. Cold reads still contact the provider; logos, audio, ads and authenticated preview routes retain their own existing delivery mechanisms.

Dry-run cleanup: php artisan news:prune-public-images
Apply cleanup: php artisan news:prune-public-images --execute
Only generated 64-hex WebP names and expired index pointers are eligible. Original images, revision markers and text watermark marks are never removed. This is age-based retention, not a hard disk quota. Monitor VPS free space and adjust retention.

## Optional Cloudflare or another reverse-proxy CDN

Keep Backblaze private. Proxy the publisher hostname through your CDN, pointing it to Dokploy. Use Full (strict) HTTPS. Enable NEWS_IMAGE_CDN_TTL=60 only after accepting the short edge staleness window on unpublish/delete/logo changes. The application permits shared caching only on successful anonymous cookie-free public image responses and removes the newly issued session cookie on those responses. It retains no-cache for other requests. Configure your edge to cache only GET/HEAD /news/{slug}/image and /news/{slug}/inline-image/{asset} with the expected response type, exact publisher hostname and full query string (including edition and width). Respect origin Cache-Control; bypass requests carrying cookies, Authorization, Range, or unknown query parameters, errors, redirects, private previews, authenticated routes, and HTML. Do not set a forced edge TTL or ignore origin restrictions. If the CDN cannot honor these conditions, leave CDN TTL disabled. Purge the specific public image URLs on urgent takedowns and watermark changes; the external CDN is not automatically configured or purged by this application.

## Verification after deployment

Request the same real published article image URL twice with curl -sS -D - -o /dev/null. The second successful request should report X-News-Image-Cache: HIT (if indexing enabled and no concurrent mutation). Verify a different width is separately cached, and a draft/unpublished article is not publicly reachable even if its derivative still exists. Confirm actual object requests in Backblaze and CDN cache status only after configuring the edge. No dependencies or schema changes.
