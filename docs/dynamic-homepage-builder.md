# Dynamic homepage and campaign management

## Use
In Website Design, switch Homepage mode to Dynamic blocks. A suggested layout is created from the current category sections and enabled legacy placements. Add, remove, move or reorder blocks, choose a category and layout, and set bilingual heading overrides. Save the draft, preview it and publish only when satisfied. Existing template mode and the previous settings remain available. The shared masthead, navigation and footer are unchanged. Dynamic headlines and video are separate components rather than the combined legacy Daily Briefing.

The initial limit is 60 total blocks, including unique built-in components and repeatable category/ad blocks. This is a deliberate resource and form-input guard, not a requirement to fill fixed slots. No arbitrary HTML or script is accepted.

For a new ad placement, add an Advertisement placement block, select Custom, name it (e.g. Header 1), and save. Assign campaigns to the named placement in Advertisement management. Existing placements can also be selected. Publish the draft to activate its structure. Moving a custom block retains its placement ID. Removing it hides campaigns without deleting them. Reassign retired campaigns in the manager.

Every enabled placement (including legacy layouts) now renders all active, in-date campaigns with a creative, newest first. Each is a separate banner with its existing click/impression URL, responsive creative and lazy loading. Empty placements disappear. Draft previews do not count ad impressions or redirect clicks. Publisher ownership and tenant-scoped queries remain required. The page cache stores placeholder slots only and renders their campaigns live. Cache limits cause safe live bypass on exceptionally large layouts.

Campaign manager supports status/search/placement filters, counts, creative thumbnails, direct image upload through existing quota-protected storage, scheduled dates, quick pause/enable, contract metadata and lifetime impressions/clicks/CTR. Existing CSV export remains available. Upload originals are retained; responsive ad preparation is still an offline operation using the existing news:prepare-ad-images command. No billing or ad auction functionality is added.

## Deployment
No database migration required: builder is stored in draft/published JSON and custom placement identifiers fit the existing varchar(30). Tenant return mapping handles category IDs and pinned article IDs; stable placement identifiers are not remapped. The older latest-winner selector is retained for compatibility with existing internal audits, but is no longer used by the ad rendering partial.

## Acceptance
Run PHPUnit suites DesignTest, HomepageFragmentCacheTest, PublicAdvertisementSelectionTest, TenantReturnMappingTest, and existing full CI. Verify >8 category sections, all block types in both editions, reordering and draft isolation, multiple active ads in legacy and custom placements, expired/future/paused/foreign campaigns hidden, independent analytics, pause/enable on cache hits, direct uploads and quota enforcement, disabled/retired placements, mobile and desktop layouts, theme variants, and rollback by selecting the existing template. Verify publisher round-trip export/import with dynamic blocks before migrating such a publisher. No live browser or full suite result is claimed.

## All-theme blocks and lead photographs
Dynamic blocks are honoured by every news theme, including Nepal News HD. A suggested Nepal News HD layout begins with province news and, when no custom category sections are saved, includes its standard topic categories that exist in the publisher. Dynamic mode uses the shared block renderers and theme styling rather than the fixed Nepal HD home composition. Header news, video, shorts and banner placements can be removed and reordered independently; the site masthead/navigation and footer are not content blocks. Existing published designs are not changed automatically. Lead photographs are bounded by the viewport below the sticky masthead; the footer uses local SVG social icons with accessible names.
