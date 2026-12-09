# Controlled homepage benchmark — phases 11.9 and 11.10

This procedure measures the effects of file vs Redis candidate caching, the Redis news-fragment cache, and gzip separately. It is an operator-run experiment, not an automatic deployment or production load test. Only test an authorized isolated staging publisher with representative data. Do not use the real production domain or run during migration/import/AI batches. CI and the acceptance checks for PRs 80–82 must pass first; do not enable the fragment cache before its security tests pass.

## Fixed controls

Use one deployed Git commit (including the video index migration, verified backup and migration review), same publisher/data snapshot, one app replica, same CPU/worker settings, same PostgreSQL, same external load generator and network path. Disable HOMEPAGE_PROFILE and PUBLIC_PAGE_PROFILE. Keep CACHE_STORE=file, SESSION_DRIVER=database, QUEUE_CONNECTION=database, PUBLIC_FEED_TTL=20, PUBLIC_FEED_SINGLE_FLIGHT=true, PUBLIC_FEED_STALE_SECONDS=10, HOMEPAGE_VIDEO_SELECTION=true, HOMEPAGE_MICROCACHE_TTL=5, HTTP_COMPRESSION_MODE=safe throughout. Keep all other flags unchanged. Verify the current Redis service remains private and authenticated. Do not clear caches globally.

| Variant | PUBLIC_FEED_CACHE_STORE | HOMEPAGE_MICROCACHE | Request encoding |
| --- | --- | --- | --- |
| A | file | false | identity |
| B | redis | false | identity |
| C | redis | true | identity |
| D | redis | true | gzip |

A/B/C require distinct application environment configurations and fresh containers; C/D share a deployment. The existing B deployment may be used only if its exact commit and controls match. No DB restart needed. Record the order and time of each trial; repeat B at the end if possible to detect drift (use another output filename). Never force a merge or enable auto-deployment to conduct this experiment.

After each config change, verify the deployed revision in Dokploy and inspect the effective application config without printing secrets:

    APP=$(docker ps --filter name=news-platform-news-platform-lkjt1j --format '{{.ID}}' | head -n 1)
    docker exec -u www-data "$APP" php artisan news:feed-cache-check
    docker exec -u www-data "$APP" php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach(["lnn.public_feed_cache_store","lnn.public_feed_ttl","lnn.public_feed_single_flight","lnn.public_feed_stale_seconds","lnn.homepage_microcache","lnn.homepage_microcache_ttl","lnn.homepage_video_selection","lnn.homepage_profile","lnn.public_page_profile","cache.default","session.driver","queue.default"] as $k) echo $k,"=",json_encode(config($k)),PHP_EOL;'
    docker exec "$APP" printenv HTTP_COMPRESSION_MODE APACHE_MAX_REQUEST_WORKERS
    docker exec "$APP" sh deploy/compression-check.sh https://YOUR-STAGING-PUBLISHER

The compression probe requires safe mode and verifies the origin/public compression behavior separately; see docs/http-compression.md. Verify publisher identity, both language editions, draft/unpublish behavior, session isolation, live ads, scheduled visibility and migration status before load.

## Run on a separate computer

Download deploy/homepage-benchmark.py from this repository (or use a local checkout). Python 3.9+ standard library only. Do not execute it inside the application container or on the VPS. HTTPS certificate verification is on; redirects are rejected. No authentication, retained cookies, POSTs, administrative routes, database operations or env changes. Only / and /en are accepted. Replace the origin and revision with the actual authorized staging origin and deployed commit; use identical arguments for each variant except variant/output. Start with 1,5,10,20 concurrency and 200 requests per level, three rounds with a 5-second pause. If any guard fails, investigate before attempting a higher level; do not weaken thresholds merely to reach a larger number.

    python3 deploy/homepage-benchmark.py run --origin https://YOUR-STAGING-PUBLISHER --revision YOUR_DEPLOYED_COMMIT --variant A --confirm-staging --output A-ne.json
    # Change the environment to B and verify it before running:
    python3 deploy/homepage-benchmark.py run --origin https://YOUR-STAGING-PUBLISHER --revision YOUR_DEPLOYED_COMMIT --variant B --confirm-staging --output B-ne.json
    # Change the environment to C and verify it before running:
    python3 deploy/homepage-benchmark.py run --origin https://YOUR-STAGING-PUBLISHER --revision YOUR_DEPLOYED_COMMIT --variant C --confirm-staging --output C-ne.json
    # D uses the same deployment as C:
    python3 deploy/homepage-benchmark.py run --origin https://YOUR-STAGING-PUBLISHER --revision YOUR_DEPLOYED_COMMIT --variant D --confirm-staging --output D-ne.json

For English repeat with --path /en and distinct filenames. Add --expect-marker with a known public title to preflight-check representative content (same marker for that edition, fixed across variants). The runner validates status, content type, HTML, negotiated encoding, and expected microcache headers (a HIT required in C/D preflight). A/B cannot be distinguished by HTTP headers; verify the effective store using the server diagnostic above. Report revision is operator-supplied, not remotely attested. It aborts starting new requests on HTTP/connection/encoding/cache-header errors or a completed response exceeding 5 s, and stops later levels when p95 exceeds 1.5 s. Already running requests can finish; per-socket timeouts are not an absolute wall-clock deadline. Maximum 50 concurrency, 1000 requests per round and three rounds. There is no claim of sustained production capacity.

## Resource measurements

On the VPS, in separate SSH terminals during each trial:

    vmstat 1
    docker stats

Capture the same active test intervals, including CPU idle, runnable tasks, I/O wait, CPU steal, application/PostgreSQL/Redis/proxy CPU and memory. Avoid other diagnostics that execute expensive queries during load. Record deployment revision, DB migration state and environment settings alongside each JSON report.

## Compare

    python3 deploy/homepage-benchmark.py compare A-ne.json B-ne.json C-ne.json D-ne.json

The compare command refuses mismatched revisions, origins, editions, settings or failed/incomplete reports. It shows median round throughput, median round p95, worst max latency, average encoded body bytes and HIT percentage. Individual JSON files include p50/p95/p99/max response-header and full-response latency, error reasons and cache state counts. Response-header latency approximates TTFB but is not a precise first-byte measurement. Each request makes a new connection; gzip is decoded locally for validation, so load-generator CPU can affect measured throughput. The timing excludes body validation but the round wall time includes it. Compare with external browser measurements later; no browser assets or authenticated workflows are simulated here.

A → B isolates the candidate cache store; B → C isolates rendered news fragment caching; C → D isolates wire compression for eligible cookie-free homepage requests. Use measured differences, not assumed savings. If C/D improves throughput but creates stale or incorrect content, reject it. Restore the known-good configuration on any failed acceptance check. No production rollout until complete staging verification and longer representative load tests.
