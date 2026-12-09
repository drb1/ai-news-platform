# Newsroom loading and campaign editor

## Source audit
The former campaign page fetched every media asset and rendered the full asset dropdown in its create form and every edit form on the current page (up to 26 copies). It also rendered original GIF previews and read derivative metadata for each displayed campaign. The new list renders names, metrics and edit links only. Dedicated create/edit pages load at most the selected creative; the owner-only, tenant-scoped search endpoint returns up to 20 id/name pairs per page and is throttled. Previews load only when explicitly opened. Campaign validation, private storage and scheduling remain intact.

Campaign counters and lifetime impression/click sums use one aggregate query instead of five. Newsroom article status counts use one grouped query instead of six, and the article list uses simple pagination and a narrow projection without article body or legacy JSON. No shared caching of authenticated data is introduced.

## Runtime audit
Set ADMIN_REQUEST_PROFILE=true in the application environment and rebuild/redeploy with the normal Laravel configuration cache procedure. Sign in normally; open the newsroom article list, advertisement list, create/edit forms, media search and other slow pages. Repeat each page several times. Inspect the latest "Newsroom performance profile" log entries. The optional GET-only middleware records elapsed milliseconds, aggregate database query count and milliseconds, status, named route and allocated PHP memory. It does not emit SQL or bindings. Disable the setting after the short audit. Query logging temporarily retains query details in process memory; avoid enabling continuously in production. No credentials or session values should be copied into reports.

The article editor and website design can still fetch large media lists; audit those independently before a broader refactor of their structured editor and asset selector. Database timings and browser network/paint measurements must be collected on the deployed server. No live benchmark or full-suite pass is claimed.

## Public changes
Full-width lead photograph with natural aspect ratio, no desktop max-height letterboxing. Keep fallback logo contained. Standard banner images have a maximum display height of 100 CSS pixels, without distorting artwork; square ads keep their existing sizing. Ticker uses transform-only CSS animation with sequential headlines, pause/resume, hover/focus and reduced-motion handling. Rounded date treatment applies to the desktop header and mobile drawer (the existing compact mobile header hides its date).

## Acceptance
Run full PHPUnit and container smoke CI. Verify campaign form opening, searching/paging media, selecting existing media, uploading, validation errors, saving, status filtering, owner restrictions and cross-tenant IDs. Compare response sizes and DB metrics with real media volume. Check both homepage modes and editions at mobile and desktop widths, including reduced-motion setting, 100px cap and unchanged square creatives. Rebuild CSS assets and verify the new JS version. No migrations required.
