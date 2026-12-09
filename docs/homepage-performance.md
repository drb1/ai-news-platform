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
