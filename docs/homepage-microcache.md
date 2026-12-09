# Homepage microcache — staging trial

This opt-in feature caches only the public first-page news fragment, not the entire HTTP response. Header, footer, menu, CSRF token, session, newsletter messages and forms stay live. Advertisement locations in the fragment are captured as random HTML comment markers, never as creative HTML; on every hit/miss the live tenant-scoped ad selector renders the current campaign for each slot. Campaign scheduling and browser impression tracking remain live. The assembled response is private, no-store. This is not a CDN/edge cache.

Enable only after automated checks pass and a representative staging deployment is available:

    PUBLIC_FEED_CACHE_STORE=redis
    HOMEPAGE_MICROCACHE=true
    HOMEPAGE_MICROCACHE_TTL=5

The feature is off by default. TTL is bounded to 0–10 seconds; 0 disables it. It uses the existing dedicated Redis store and publication revision. Keys include tenant, edition, request origin, current published design, publisher timezone and revision; existing model after-commit article/category/AI-output hooks rotate the revision. Changes not passing through those hooks (bulk SQL, scheduled boundary, other model changes, invalidation failure) can leave a public fragment stale for at most the configured TTL from render start. No stale-while-revalidate beyond that lifetime. Article detail/media routes keep their original live checks. Do not enable this feature if immediate removal from all listing HTML is an absolute requirement. Rollout must include verification of the actual publishing/unpublishing/translation workflows; a CLI revision invalidation alone does not prove them.

Only guest GET requests to / and /en without query string or nonstandard conditional/auth headers qualify. Signed-in readers and newsroom users, personalisation-enabled sessions, preview/demo, pagination, search, article/category/Shorts and non-GET routes use normal rendering. A defensive form/CSRF check prevents storing unexpectedly session-bearing fragments, but any future template change must be reviewed for private data. The cache is capped at 512 KiB per fragment and 64 ad slots. Atomic refresh lock is 10 seconds; competing readers wait at most 100 ms then render live. A slow/failed Redis connection may itself add latency; exceptions fall back to live. No DB migration and no cache flush needed.

Check two sequential requests to each language on the same staging domain:
    curl -sS -D - -o /dev/null https://YOUR-PUBLISHER/
    curl -sS -D - -o /dev/null https://YOUR-PUBLISHER/
Expect X-Homepage-Cache MISS then HIT within five seconds, private/no-store. Query/auth bypass may omit the header; cache failure returns BYPASS. Check page content and current advertisements, verify session-specific CSRF tokens and forms, compare distinct publishers and languages, and test draft/unpublish, translation updates and expiry. Test Redis unavailable in an isolated environment. Do not expose Redis or flush shared caches.

Benchmark from a separate host, with profiling disabled and all other settings fixed; compare disabled/enabled throughput, p95/p99, failed requests and server CPU. Actual performance improvement is not yet measured. Roll back by setting HOMEPAGE_MICROCACHE=false and redeploying; no need to change Redis or delete keys (they expire).

## Temporary web-runtime diagnostics

If a CLI/synthetic request returns MISS but ordinary Apache requests omit the cache header, set HOMEPAGE_MICROCACHE_DIAGNOSTICS=true in the isolated staging application's environment and deploy a fresh container. This is off by default; it does not change cache eligibility or response headers. Make a few sequential GETs to each edition (direct Apache and public HTTPS) and inspect server logs for "Homepage microcache diagnostic". Each event records only website ID, named route, PHP SAPI, state and a fixed reason code. No raw URLs, headers, cookies, tokens, IPs, cache keys or HTML are logged. SKIP identifies the first eligibility failure, BYPASS a cache/fragment guard, and HIT/MISS a fragment assembly attempt. If there are no events, check deployed version, effective web configuration and log channel before assuming a cache fault. Turn diagnostics off after the short test; do not benchmark with it enabled. No database migration or global cache clear is needed.

### Apache empty-header compatibility

Actual Apache requests previously logged SKIP/authorization_or_range even though the synthetic Laravel request produced MISS. The guard now treats empty or HTTP optional-whitespace-only Authorization and Range values as absent, while any nonempty value (including malformed or duplicated nonempty headers), PHP/server authentication indicators, signed-in guards and personalised sessions still bypass. Apache's authorization forwarding configuration is unchanged. Distinct diagnostic codes are authorization_header, server_authorization and range_header; no actual credential or header content is logged. Verify anonymous MISS/HIT through both the origin and public endpoint, then confirm that explicit nonempty dummy Authorization and Range requests do not receive X-Homepage-Cache. Test real signed-in sessions and publisher isolation separately. A regression test models the empty server variables; the exact original Apache value and runtime improvement still require live verification.
