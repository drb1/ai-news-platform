# Sponsorship and commercial delivery

## Deployment

Back up the database and deploy staging with the normal migration process. Verify the new migration 2026_12_10_210000_add_sponsorship_reporting has run before using campaign analytics. Existing campaigns, lifetime counters, originals and placements are retained; only new daily aggregates are collected from this release. There are no new dependencies or environment variables.

## Newsroom

Advertisements > Delivery diagnostics & settings: schedule, enabled placements, owned media and prepared variants; manually open origin and width URLs. This is a readiness inspection, not an ad blocker detector or a storage uptime guarantee. Browser blocking, offline requests and storage failures can all make images unavailable. Compare Network/Console in a clean browser and the reader's own settings. No forced fallback to bypass filters.

Advertisements > Sponsored articles: owner can add sponsor name and optional HTTPS sponsor website to an existing article without changing publication status. The reader article and shared story thumbnail show visible sponsorship disclosures. Review disclosure on each theme and both editions. Use this only for genuine commercial partnerships, including proper editorial oversight.

Advertisements > Performance report: measured lifetime counters and last 30 days of UTC aggregate activity; CSV export. Owners can create one seven-day signed read-only link per campaign. New link replaces the previous one; revoke invalidates immediately at the origin. Treat the link as a bearer credential, do not share publicly; it is scoped to the campaign and does not disclose contract amounts or reader details. This is a report portal, not a separate advertiser login/account system.

## CDN

Enable the central image CDN for a local publisher only after DNS, HTTPS and the prior CDN deployment checks succeed. Then enable the separate commercial CDN switch under Delivery diagnostics. Active campaigns with published placements can use /media/{website_id}/advertisements/{advertisement_id}/image?w=720 (360/720/1440 allowed). Optimised local derivatives are served before any remote original check. Original fallback remains no-store. No ad tracking or click endpoints are served through the CDN. Respect origin Cache-Control; do not cache errors, Cookie/Authorization/Range requests or ignore width query parameters. Only optimized derivatives can use the bounded edge TTL (max 60s). For urgent campaign removal, purge its URLs manually; pausing stops origin delivery, not already cached copies. Commercial CDN remains off by default.

## Validation

- Confirm images load with no blocker, animated originals or verified derivatives retain presentation, and disabled/unpublished slots do not render.
- Compare a reader's normal blocker-enabled browser with an explicitly allowed test browser; blocked requests are respected.
- Verify actual image load and at least 50% container intersection triggers one measured impression per placement on a page; direct sponsored link click records via POST. DNT/GPC opt-outs skip measurement. Keep CSRF and existing rate limits. Legacy GET redirect still navigates but no longer counts prefetches as clicks.
- Check aggregate counts, UTC daily rows, reports, CSV, expired/revoked links, editor restrictions and cross-tenant rejection. No visitor IDs, new tracking cookies, inferred blocked counts or historical backfill.
- Verify disclosure in Nepali/English, public and newsroom pages. Optional support message is nonblocking and off by default.
- Dedicated-server publisher migration/export/import of the new reporting fields and commercial metrics has not been extended by this release. Keep central hosting enabled for rollout; test transfer preservation separately before moving sponsored publishers.

This does not guarantee detection or circumvention of blockers, nor independently establish privacy-law compliance. Daily counts remain approximate measured events, not unique people or independently audited billing data.
