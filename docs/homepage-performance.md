# Homepage performance

## First optimisation

The public first page uses the existing tenant/edition-specific, bounded PublicFeed candidate-ID cache and fetches at most 13 articles for its 12-story lead list. It no longer executes a full eligible-archive count. Every cache hit rechecks visibility and edition on the live tenant-scoped query. Later pages, search, category pagination and owner preview retain their previous behaviour. The default feed TTL remains 20 seconds (PUBLIC_FEED_TTL, bounded to 0–60 seconds; zero disables caching). Existing model-event invalidation and expiry remain in place. No rendered HTML, reader session, advertisement or CSRF data is shared.

## Diagnostics

Set HOMEPAGE_PROFILE=true temporarily in the deployment environment and reload the application's configuration using the normal deployment process. Requests to / and /en emit a "Homepage performance profile" log record with site ID, route, status, elapsed milliseconds, database query count, summed query milliseconds, and estimated other elapsed time. No SQL text, query parameters, session IDs or reader identifiers are written by the profiler. The timer starts after tenant lookup, so it is not end-to-end network latency. Query logging adds overhead and the other-time estimate includes more than CPU execution. Disable profiling after short diagnostic runs.

Use the same target, concurrency and request count for before/after comparisons. Prefer a separate load-generating host to avoid measuring curl/TLS client CPU on the application server. Record vmstat and docker stats during the benchmark; compare request throughput, status codes, median and p95 TTFB. Do not increase concurrency on production until latency and CPU utilisation have improved. Use a staging publisher with representative data for more aggressive tests.

No database schema migration is needed for this optimisation. Existing read indexes should be measured with EXPLAIN before adding new indexes. Do not assume the change achieves a particular speedup until the deployment is benchmarked.
