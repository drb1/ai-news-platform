# Staging performance acceptance

Run against staging only, using the deployed publisher and platform HTTPS origins:

    sh deploy/performance-check.sh https://publisher.example https://platform.example 5

The script makes sequential GETs, one second apart, validates TLS, never follows redirects, checks public 200 responses and protected guest redirects/denials, and reports individual timings plus average/max warm TTFB. It does not authenticate, mutate editorial records or generate artificial traffic concurrently. The application may still write ordinary sessions, logs, and caches. A single sample has no warm summary. Redirects and 401/403 are not authenticated success; inspect the login destination and test signed-in pages separately.

## Authenticated checks

Temporarily set ADMIN_REQUEST_PROFILE=true in the staging deployment environment and redeploy normally. Sign in using your existing publisher and platform accounts. Open the newsroom list, article editor, media library, platform dashboard, hosting, publishers, plans and server storage. Repeat each page five times without saving changes. Check HTTP status and browser Network TTFB. Record the route-level duration_ms, db_ms, db_queries, db_max_ms, response_bytes and peak_memory_bytes from the existing Newsroom performance profile and Platform performance profile log entries. Disable profiling afterward and redeploy normally. Never share cookies, credentials, full exception logs or environment dumps.

Run the existing runtime-report.sh and tenant-scoped news:admin-counter-check and news:admin-preview-check (as www-data) to distinguish query, memory and thumbnail performance. The optional admin query-plan diagnostic defaults to EXPLAIN; only use --analyze when authorised and staging is quiet.

## Proposed acceptance criteria

- Public warm TTFB under 300 ms, newsroom under 300 ms, editor under 500 ms and platform dashboard under 400 ms; report observed timings separately from targets.
- No unexpected HTTP status, transport errors, 500/503, unauthorized access or cross-publisher leakage.
- Thumbnail checks must return derivatives, not original fallback; compare actual size and warm timings.
- SQLite, PostgreSQL and Docker CI all pass. A green HTTP smoke result alone is insufficient.
- Record staging revision, deployment time, server resources and dataset size before comparing results.

No database schema, runtime code, environment defaults or production changes are made by these files.
