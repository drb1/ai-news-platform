# Homepage performance

## First optimisation

The public first page uses the existing tenant/edition-specific, bounded PublicFeed candidate-ID cache and fetches at most 13 articles for its 12-story lead list. It no longer executes a full eligible-archive count. Every cache hit rechecks visibility and edition on the live tenant-scoped query. Later pages, search, category pagination and owner preview retain their previous behaviour. The default feed TTL remains 20 seconds (PUBLIC_FEED_TTL, bounded to 0–60 seconds; zero disables caching). Existing model-event invalidation and expiry remain in place. No rendered HTML, reader session, advertisement or CSRF data is shared.

## Diagnostics

Set HOMEPAGE_PROFILE=true temporarily in the deployment environment and reload the application's configuration using the normal deployment process. Requests to / and /en emit a "Homepage performance profile" log record with site ID, route, status, elapsed milliseconds, database query count, summed query milliseconds, and estimated other elapsed time. No SQL text, query parameters, session IDs or reader identifiers are written by the profiler. The timer starts after tenant lookup, so it is not end-to-end network latency. Query logging adds overhead and the other-time estimate includes more than CPU execution. Disable profiling after short diagnostic runs.

Use the same target, concurrency and request count for before/after comparisons. Prefer a separate load-generating host to avoid measuring curl/TLS client CPU on the application server. Record vmstat and docker stats during the benchmark; compare request throughput, status codes, median and p95 TTFB. Do not increase concurrency on production until latency and CPU utilisation have improved. Use a staging publisher with representative data for more aggressive tests.

No database schema migration is needed for this optimisation. Existing read indexes should be measured with EXPLAIN before adding new indexes. Do not assume the change achieves a particular speedup until the deployment is benchmarked.


## PostgreSQL execution-plan audit

After the staged release passes verification, run from the application container:

    php artisan news:public-read-audit --domain=your-publisher.example --edition=ne
    php artisan news:public-read-audit --domain=your-publisher.example --edition=en

These commands use estimated EXPLAIN plans; they do not execute the feed SELECTs. The report includes the homepage, latest, popular, shorts, hero video and up to eight configured category section query shapes, existing relevant indexes and selected PostgreSQL settings. Candidate queries select IDs; the hero and video showcase plans fetch rows as the application does. The audit does not measure eager-loading queries, warm cached-ID rechecks, view rendering, or the full request. Use the request profiler for those.

For actual execution metrics, add --analyze during a quiet period (prefer staging with representative data). It executes the bounded SELECTs with EXPLAIN ANALYZE BUFFERS in a read-only transaction, with 3 seconds per statement and 500 ms lock timeout. Any failure stops the audit rather than returning misleading partial results. Never run it during a load test. Index definitions and plans are operator diagnostics; retain privately. This command creates no indexes, changes no database settings persistently, and requires no migration.

Compare estimated and actual row counts, scan types, sort nodes, buffer reads, and execution times before proposing changes. A sequential scan alone is not proof that an index is needed. Review representative Nepali and English editions separately.


## Targeted Shorts optimisation

The London Nepal News baseline on 9 December was 109.246 ms and 13,515 shared hit blocks for the four-row Shorts candidate query, versus 5.136 ms for the other twelve measured plans together. These were warm-buffer single-query measurements, not full-page latency.

The homepage now selects bounded candidates from explicit Shorts, the legacy media marker and each of the two recognised video category slugs. Each arm uses the same newest-first ordering and tenant-scoped public visibility. The union deduplicates IDs and applies the final limit. The existing PublicFeed cache still stores IDs only and rechecks the original visibility and Shorts predicate on every hit. The public Shorts archive pagination and other uses of Article::shorts() remain unchanged.

The additive migration creates articles_legacy_shorts_feed_idx for the previously unindexed legacy media marker. Explicit Shorts and category arms can use existing feed indexes. Verify the migration on staging; production installations with RUN_MIGRATIONS=false need an explicit approved migration step. Normal index creation can lock writes, so use a quiet maintenance window; do not deploy blindly with outstanding CI failures. No old indexes are removed and no article flags are rewritten.

Repeat news:public-read-audit --domain=... --edition=ne --analyze after migration. The shorts_candidates entry now measures the exact new bounded union query, not the old OR scan. Then repeat the same external 20-connection, 200-request benchmark and compare TTFB, throughput and CPU. The target is below 5 ms for candidate selection, not a guarantee. The audit excludes candidate hydration, cache access, request rendering and network time.

## Runtime bootstrap caches

LARAVEL_PRODUCTION_CACHE=true opts into startup-time configuration, routes and Blade caching. See docs/dokploy-deployment.md for safe rollout and rollback. This targets PHP bootstrap overhead, not the remaining 49 warm database queries. The baseline measured five profiled requests (first 246 ms/60 queries; next four mean 175.5 ms/49 queries). Compare external TTFB and throughput after a verified cached-startup deployment. Do not claim a speedup before testing.

## Request-local relation consolidation

The first public homepage page now collects the same ranked, live-validated feed rows before rendering, then eager-loads categories, authors and approved translations across all feeds in a single collection. It does not share hydrated models across requests or tenants. The hero, latest, Shorts, popular and configured section ordering are unchanged; category/search pagination and owner preview use their existing path. The flag HOMEPAGE_BATCH_RELATIONS=false restores per-feed hydration on redeploy for comparison or rollback. No migration, Redis or rendered HTML cache is introduced. A regression test compares warm query counts and rendered story marker ordering with batching off/on. Verify the same publisher and edition with the profiler enabled briefly; the target of fewer than 25 warm queries is not a guarantee. Re-run the normal benchmark with profiling disabled.


## Public candidate cache single-flight refresh

PUBLIC_FEED_SINGLE_FLIGHT=true enables per-feed atomic cache locks with a ten-second lease. PUBLIC_FEED_TTL=20 gives a deterministic soft TTL of 16–20 seconds (spread across keys), and PUBLIC_FEED_STALE_SECONDS=10 allows a bounded stale window only while another request holds the same revision's refresh lock. The lock holder refreshes synchronously; there is no background worker or deferred response task. Cold/hard-expired readers poll at most 100 ms in 25 ms intervals before querying live without writing a competing cache value. Cache or lock errors fall back to the original live feed query. Under prolonged refresh/lock failure, duplicate live queries are still possible; this is a bounded resilience mechanism, not an absolute single-flight guarantee. A new publisher revision never reuses stale IDs from an old revision. Existing scoped visibility, edition and category checks still run on every returned row. Demo/preview and disabled TTL still bypass caching. The file cache coordinates workers sharing the same filesystem in one replica; multiple replicas require a shared lock-capable store such as Redis. No Redis or migration is required for this single-instance deployment.

Disable via PUBLIC_FEED_SINGLE_FLIGHT=false and redeploy; old-style cache keys and new envelopes are separated. Set PUBLIC_FEED_STALE_SECONDS=0 to disable the stale window while retaining locking. The added tests simulate lock contention, soft/hard expiry, revision changes, empty results, exception release and unpublishing while stale. These tests are not a substitute for actual multi-process concurrent acceptance. Measure both a warm 200-request run and an expiry-boundary run, with the homepage profiler disabled during throughput tests. Keep request content/visibility checks enabled; avoid global cache flush on production.


## Apache and web-SAPI OPcache diagnostics

The optional RUNTIME_DIAGNOSTICS=true opens an Apache listener bound only to 127.0.0.1:18081 inside the application container. Do not publish this port, proxy it, or add an external route. Its document root is outside public/ and the probe also rejects non-loopback addresses and other ports. It returns only aggregate OPcache statistics, not file paths, PHP environment, secrets or phpinfo. Run docker exec APP sh deploy/runtime-report.sh as root after normal homepage warmup and again immediately after a bounded load test. The report includes RSS and proportional set size (PSS) for Apache processes; RSS double-counts shared mappings. PSS includes shared memory proportionally and is preferable for estimating total Apache memory. Neither is a complete container memory measurement.

Optional APACHE_MAX_REQUEST_WORKERS (8–150), PHP_OPCACHE_MEMORY_MB (128–512), and PHP_OPCACHE_MAX_FILES (10000–100000) apply only at fresh container startup. Defaults remain unchanged when unset. Apache configuration is syntax-checked before Supervisor starts. Select settings only after measuring actual web-SAPI usage and process memory. A 24-worker trial limits excessive concurrency but can increase queueing; do not infer improvement from configuration alone. Preserve OPcache timestamp validation disabled for immutable releases. Change one setting at a time and repeat external and same-host tests; unset the override and redeploy to roll back. Disable RUNTIME_DIAGNOSTICS after measurement. CI smoke coverage checks loopback access, web SAPI, OPcache overrides, worker config and rejection on the public listener; actual runtime verification is still required.


## Public article and category retrieval

The public article controller loads only approved translation, summary and audio outputs needed for rendering; media handlers omit unrelated relations and select only needed approved output kinds. All endpoints retain the live tenant-scoped visible lookup. The rendered route uses the same loaded article so language links do not load a second copy of its outputs. Related ranking retains its existing candidate selection, semantic ranking, session weights and ordering, but hydrates author/category relations only for the final three cards. Category archives reuse the already scoped category model and keep exact numbered pagination (including its count query). The source hash is memoized per Article instance only while all actual hash inputs remain equal; no persisted hash is blindly trusted. Comment loading, reaction counts and atomic GET view increments are unchanged. No public page HTML or private reader state is cached.

Temporarily enable PUBLIC_PAGE_PROFILE=true and redeploy to capture aggregate Public page performance profile logs for article/legacy/category GET routes. Use known published URLs in both editions, including a category second page; check statuses, visible story ordering, translation/summary/audio, comment/reaction behaviour and article counters. The diagnostic excludes early site lookup/bootstrap and reports aggregate query time, not SQL. Disable it and redeploy after collecting baseline timings. No database migration is required. Existing feature coverage and added source hash/edition/pagination tests must pass before production rollout; no latency improvement is assumed before measurement.


## Responsive protected news images

RESPONSIVE_NEWS_IMAGES=false by default; enable on a representative staging publisher after CI. With the flag enabled, public article/inline image routes accept only w=320, 640, 960 or 1280. The same live tenant and publication checks run for each request, including conditional requests. WebP derivatives preserve aspect ratio, never upscale small sources, retain publisher watermarking and use quality 78 for widths up to 640 and 84 for larger widths. The original full-size protected derivative stays at quality 90 and existing URLs remain valid. The advertised width candidates are nominal upper bounds for small legacy images; no original dimension lookup is introduced into page queries. The same source/branding/version keyed cache and generation locks are used; no bulk archive job or database migration is required.

Shared card thumbnails and article/inline photos use responsive candidates; YouTube thumbnails and publisher logo fallbacks are unchanged. Existing layout geometry and lazy/eager behaviour are retained, gallery/download uses the full protected image. ETags are weak validators based on derivative identity; Cache-Control remains public, no-cache so a previously cached image still requires live visibility revalidation. Derivatives occupy local watermark cache storage (up to four additional sizes per source), so monitor disk growth and first-hit CPU, particularly on remote object storage. Do not delete originals or flush the full cache to benchmark. Disable the flag and redeploy to roll back without deleting any files.

On staging, compare mobile and desktop network waterfalls, image transferred bytes and LCP/CLS for home, category, detail and both editions. Verify selected image widths, conditional 304, unpublishing (404), cross-publisher URLs (404), inline image, fallback, gallery/download and video swaps. Check cold generation and warm request timing, local derivative disk use and remote media round-trip. Existing card geometry is not a guarantee of good CLS on all pages; article aspect-ratio metadata is a separate follow-up. Do not infer a speedup before measuring.


## Advertisement selection

Public advertisement rendering already used a per-request collection but hydrated all active campaigns and their media before retaining the latest ID per placement. PUBLIC_AD_SELECTION=true (default) selects only enabled design slots and uses a tenant-scoped grouped MAX(id) subquery to return one live winner per slot. Eager-loads media only for these winners. Disabled slots avoid querying advertisements, and repeated enabled placements use the same request-local snapshot. The selection retains start-inclusive/end-exclusive scheduling and latest-ID precedence; it does not introduce persistent cross-request caching or require invalidation. The rollback flag restores the in-memory selection for enabled slots. No schema migration is needed.

Tracking routes and asset delivery (including animated GIFs and arbitrary original aspect ratios) remain unchanged. Missing media is not rendered. Lazy loading is retained and async decoding is requested. Cross-request campaign caching, image resizing for static ad assets and explicit dimension metadata are not included; assess them independently using representative traffic and creative requirements. Compare SQL query counts and hydrated row counts, response timings and ad rendering with flag off/on; this change reduces row volume rather than the existing two-query warm placement batch. Do not infer a speedup without measurement.


## Homepage hero and video showcase selection

HOMEPAGE_VIDEO_SELECTION=true (default) selects the newest valid YouTube ID directly in PostgreSQL, returning only one full hero article. The C collation and anchored ASCII regex match the existing 11-character PHP validation. Other supported databases use a lightweight candidate scan and hydrate the selected row. Manual mode, manual fallback, tenant visibility, ordering, and the hero's existing cross-edition/Shorts behavior are unchanged. The category showcase retains edition and news-only scopes, a valid pinned story first, five distinct video IDs, and newest-first order. It scans ID/YouTube-ID chunks without eager-loading unused records, then rechecks the original scope and hydrates only the winners. If a story is unpublished or changes during selection it can be omitted rather than showing a stale or duplicate item. No rendered HTML or cross-request video cache is added.

An additive PostgreSQL-only migration creates articles_public_video_feed_idx (website_id, status, published_at DESC, id DESC) WHERE youtube_id IS NOT NULL. No data or previous indexes are removed. Index creation can block writes; run the migration in a quiet window, after CI and a database backup. With RUN_MIGRATIONS=false run the approved migration explicitly before measuring. SQLite uses the portable candidate path and skips this index. Set HOMEPAGE_VIDEO_SELECTION=false and redeploy to restore the original queries; the extra index can remain in place. Do not roll back unrelated migrations.

The public-read audit's hero_video entry measures the new PostgreSQL one-row query and video_showcase entries measure the first narrow candidate chunk (not the final hydration, pinned lookup or full request). Compare the earlier hero execution of 21.599 ms and 1,477 shared hits against new EXPLAIN ANALYZE output, then check both language editions, manual and pinned videos, and repeat homepage profiling. Disable HOMEPAGE_PROFILE and PUBLIC_PAGE_PROFILE for benchmark traffic. Use a separate load-generating machine and identical request counts/concurrency to compare CPU, p95, p99, throughput and HTTP errors. The target of under 2 ms for the hero query is not an observed result. The showcase may add a small query to avoid hydrating unused records; a lower query count alone is not the success criterion.
