# AI News Platform — Phase 2A (multi-tenant foundation)

Independent development branch of London Nepal News prototype. No production changes. This is a **fresh database prototype**; the original initial migration is intentionally replaced. Do not run these migrations against an existing Phase 1 or WordPress database. A backfill/import migration is a separate task. Keep backups.

## Run locally
Requires Composer, PHP 8.4 with Laravel extensions (including mbstring, PDO driver, XML, curl), SQLite or PostgreSQL/MySQL. Laravel dependencies are not included.

```sh
composer install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan lnn:create-editor editor@example.com
php artisan serve
```

Use exactly the hostname in APP_URL (default `127.0.0.1`); unknown hosts return 404. Seed creates the founding publisher and complimentary licence. Never run the founder seed automatically on untrusted customer installations. Set APP_DEBUG=false and a unique APP_KEY in production. Public site `/`, login `/login`, newsroom `/newsroom`.

Provision a separate publisher (operator CLI only):

```sh
php artisan platform:provision example example.test 'Example News' --kind=lifetime
php artisan lnn:create-editor owner@example.test --domain=example.test
```

Set local DNS/hosts and serve the same application on the configured host. In real deployments verify domain ownership before provisioning, configure TLS and allowlisted hosts at the proxy, and avoid sharing cookies across unrelated publishers. `--kind=subscription --days=365` grants a fixed-term licence; `--kind=complimentary` grants a non-expiring licence. Operator-created customer licences have AI disabled until billing is ready. CLI does not collect payment. Each new organisation initially gets one website and a basic category. Plans are database records, not fixed public prices. Seat limits count membership seats across organisation websites. No self-service site creation or licence transfer yet.

## Current implementation
- Organisation, website, membership, plan, licence and AI operation log models.
- Exact hostname resolution, tenant-specific slug/legacy ID uniqueness, fail-closed ORM scopes, composite foreign keys for article/category/output relationships.
- Website-specific editor membership; global user account identity; tenant-prefixed paths and locks for new media/AI.
- Independent licence type, validity, update and hosting expiry fields; CMS entitlement check. Expired subscription blocks newsroom writes; existing public articles remain available. Hosting/update dates are recorded, not enforced yet.
- Lifetime licence has no fixed expiry; it does not grant free hosting, unlimited AI or paid upgrades. Complimentary founding publisher can use shared provider keys; other licence types deny AI for now. AI usage log tracks operation attempts, not provider invoices or credits.
- Existing four AI features and manual approval preserved. Provider calls remain synchronous; Azure audio is currently stored on the local private disk. Generated assets remain tied to original content hash.
- Minimal per-site name and tagline, not a full theme engine. Existing Phase 1 layout remains.

## Next milestones (not implemented)
1. Super admin UI and audited operator actions; verified domain onboarding, seat/site limits for all provisioning routes.
2. Separate software, managed hosting and update entitlements; subscription invoices and webhook idempotency; configurable regional pricing; credit ledger with atomic reservation and reconciliation; encrypted per-tenant BYOK; provider usage metering and quotas.
3. Queue jobs with explicit tenant context and idempotency, Redis, S3-compatible private storage, signed delivery, rate limiting, backups and load tests. No cross-tenant shared cache without keys.
4. Self-hosted distribution: signed licence manifests, offline/grace validation and safe update channels. No remote kill switch for perpetual licences. Customer-owned storage/keys; clarify support terms.
5. WordPress migration preserving legacy URLs, media credits and publication history; staging tests before domain switch.

## Validation
Run `php artisan test` or `vendor/bin/phpunit` after installing dependencies. Includes prior editorial workflow tests and additional tenant isolation, same-slug and expired-licence tests. In the authoring environment Composer, mbstring, PDO database drivers and XML extensions were unavailable; PHP syntax checking only was performed. Tests have not been executed. Not production-ready; do not provision paying customers until security, billing and deployment tests are complete.

## Phase 3: Super Admin (development)
After pulling this branch into an existing Phase 2A local environment:
```sh
php artisan migrate
php artisan platform:create-admin platform-admin@example.test
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
```
Set PLATFORM_ADMIN_HOST=localhost in .env (or use another distinct operator hostname). Keep APP_URL=http://127.0.0.1:8000 for the founding publisher. Open http://localhost:8000/platform-admin for the central dashboard, and http://127.0.0.1:8000/newsroom for publisher operations. Use separate email accounts. If localhost resolves to IPv6 only, use a distinct mapped host and set PLATFORM_ADMIN_HOST accordingly. Production requires a dedicated operator hostname, TLS, host-only cookies, access controls and MFA before customer use.
Super admin can provision organisations with a fixed-term, lifetime or complimentary licence; configure new versioned plans and GBP/NPR/USD/AUD/EUR catalogue prices; manage site activation after manually verifying ownership and TLS; suspend/renew licences with a reason; view operation counts and audit records. Website and licence limits are checked on site creation. No automatic payments, DNS proof, revenue data, editor onboarding UI, hosting/update enforcement, credit ledger, BYOK or self-hosted licence verification are implemented. Operator CLI actions from Phase 2A are not part of the web audit trail. Run vendor/bin/phpunit before merging. Existing installations should run only the new additive migration, not migrate:fresh.

## Phase 4A: Billing and AI settings (sandbox)
Additive migration: run php artisan migrate, then php artisan optimize:clear. On the primary publisher host sign in as owner and open /newsroom/billing. The page works even if a fixed-term licence has expired, though CMS writes still require a valid licence. Editors cannot access billing. Only the primary website's owner is authorised until organisation-level memberships are added.
Stripe checkout is deliberately restricted to APP_ENV=local/testing, BILLING_TEST_ENABLED=true, sk_test_ and whsec_ credentials. Use a disposable test database. Never use the test database for real customers or migrate sandbox grants into production. Run Stripe CLI login and stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.expired --forward-to http://localhost:8000/platform-admin/stripe/webhook. Use the listener signing secret in STRIPE_WEBHOOK_SECRET and clear config. The webhook verifies the exact raw payload signature and timestamp, paid status, test mode, stored session, reference, amount and currency. Fulfilment is transactional and order-idempotent. Checkout return is informational only.
Same-plan GBP monthly/annual catalogue purchases extend fixed-term licences manually; lifetime conversion removes software expiry. Not recurring subscriptions, and no new customer self-checkout. One outstanding software order per organisation; failed or abandoned orders require operator reconciliation (no cancellation UI yet). Payment refunds, disputes, invoices, tax, renewal automation and financial reporting are not implemented. No live payments allowed. Hosting and updates remain separate.
Prepaid sandbox credit ledger uses integer units and organisation locking, with one debit per generation attempt. Failed provider attempts are not automatically refunded; reconcile manually in a later phase. Sandbox bundles and operation unit costs are provisional config values, not provider token prices. Shared platform AI with test credits is off by default; enabling BILLING_ALLOW_TEST_AI locally can incur actual provider costs. BYOK keys are encrypted at rest using APP_KEY, hidden in serialization and never rendered or flashed. No automatic fallback to shared keys. Production BYOK requires TLS, safe secret rotation, provider usage limits, and full security review. Keep keys out of git. Existing complimentary founder access remains unchanged until the owner selects another mode.

## Phase 5A: Professional publisher CMS
Run the additive migration with php artisan migrate and clear caches. New newsroom sections include filtered articles, category management, private image library, staff roles, scheduled/archived status, editorial events, SEO descriptions, Markdown formatting, and image-only advertisement campaigns. Existing plain articles and their AI source hashes remain compatible. Markdown HTML is stripped and unsafe links disabled. Contributors may only access their own articles and save drafts or submit for review; only owner/editor may publish, schedule or use AI; only owner manages staff and ads. New staff accounts require unique emails; invitation and password reset UI is pending. Seat limits are enforced on staff creation. No destructive media/category deletion; existing category slugs with articles cannot be changed. Article status changes use numeric optimistic revision checks. All times are UTC. Run php artisan news:publish-due manually or php artisan schedule:work locally; production requires scheduler cron, e.g. artisan schedule:run every minute. Inactive sites and inactive CMS licences are skipped. Only published articles are public. Ads use uploaded images, HTTPS links, a label and start/end dates; no scripts or campaign analytics. The latest active banner per placement is displayed. Full WYSIWYG editing, video media, invitation workflow, article revision restore, ad impressions, advanced themes and production security/load testing are pending. No billing changes in this phase.

Formatting toolbar inserts Markdown syntax (not a WYSIWYG editor); inline remote images are disabled. New editorial regression tests cover contributor permissions, scheduling, stale revisions, staff/category management, ad visibility and Markdown rendering. Tests have not been executed in the authoring environment.

## Phase 6A — publisher design builder
Based on Phase 5. Run additive migration and optimize:clear. Owner-only /newsroom/design offers media-led, classic and compact templates, branding, logo from private media, colours, ordered category navigation, eight configurable category blocks (grid, featured, video, vertical shorts), search and five ad slots. The media-led template is the default for sites without settings. Save a design draft, preview on the same tenant, publish separately; discard resets draft to published. Video articles store an optional validated YouTube video ID, use uploaded featured images and link to YouTube on the article page (no third-party embedded players or automatic video import). Video and shorts blocks need matching published articles with IDs. Layout is an original interpretation of media-led news sites, not copied third-party code or assets. Full drag-and-drop, embedded playback, static pages and social links are deferred. Billing unchanged. Runtime and browser tests remain required.

Phase 6 regression tests cover owner-only design settings, draft/preview/publish/reset, stale revisions, foreign category/media IDs, safe templates and colours, published-only search and video blocks. They have not been executed here.

## Local demo content
After migrating, run `php artisan news:demo --layout` on the local loopback publisher. This creates up to 24 explicitly fictional Nepali sample articles, eight compressed generated images and eight categories; it configures and publishes the demo homepage (replacing saved homepage sections and any unpublished design draft when --layout is supplied). Without --layout, an existing design is preserved. It never overwrites existing article rows; reruns skip existing demo slugs. Existing real articles are not replaced. `php artisan news:demo --archive` hides demo articles without deleting them; it does not restore the old homepage layout. Use a local development database, never production. Public article visibility excludes demo data outside local loopback; sample video/short cards have no playable video or fabricated YouTube ID. Demo AI generation is restricted to local loopback and normal AI entitlements; disable it with DEMO_AI_ENABLED=false. No automatic seeding on migration.

## Visual editor and local AI testing
The visual editor preserves existing plain/Markdown content until edited, then stores allow-listed HTML. Server-side sanitization strips unsafe tags/attributes; provider inputs use plain text. Author byline is separate from the creator ID and contributor ownership. Owners/editors can create a bilingual category in the article form. Demo AI is permitted only on local loopback with the usual licence/provider checks; DEMO_AI_ENABLED=false disables it. Real API charges may apply. No automatic generation.

## Media-led dark theme
The lead template uses the supplied Nepal Lead screenshot as a structural reference: centered masthead, compact menu/search, breaking bar, stacked headlines, large hero, latest-story strip and modular dark programme grids. The founder organisation uses the supplied London Nepal News logo when no uploaded custom logo is set, with brand blue #21418e and red #de1d3e. Other publishers keep configurable branding. Classic and compact themes remain light. Reduced-motion settings disable hover animation. This is a responsive adaptation, not a pixel-perfect browser-verified clone.

## Reference layout refinement
The Media Lead homepage now uses a compact single masthead, red ticker, centered headline stack, wide hero, six-tile desktop latest-news carousel, continuous dark editorial canvas, programme grids, spotlight, wide feature and shorts. Image corners use 9px (article images 12px). Founder red is #DE1C3E. Separate optional ad slots follow each of eight configured blocks; extra slots permit a second banner. Real ads are never duplicated automatically. Run `php artisan news:demo --layout` only in the local environment to populate additional fictional stories and publish the reference-inspired demo arrangement (replaces current design section settings/draft; existing articles and outputs are preserved). No migration required. Desktop/mobile visual matching remains subject to browser review.

Existing demo articles and their approved AI results are not replaced by the refreshed demo seed. The seed adds missing stories only. Banner preview state is resolved before Blade child sections render. For a real site, configure actual campaigns under Ads and enable the corresponding slots in Design.

## Homepage masthead and featured video
Media Lead removes homepage pagination while preserving category/search paging. Shorts are automatically promoted immediately below the featured video, retaining their original ad slot numbers. Configure the 11-character Homepage video ID in Design, save and publish; otherwise the latest published video article supplies the ID. If none exists, the site shows a video placeholder. Video starts muted when in view, with standard controls hidden, subject to browser and YouTube restrictions. Stop/play and a YouTube watch link remain accessible; reduced-motion preference suppresses autoplay. Embedded YouTube data sharing requires appropriate privacy/consent review before public launch. The founder wordmark uses white London, #DE1C3E Nepal and white News, with UK/Australia below. No migration or reseeding required.

## Category grid and menubar
Media Lead uses an always-visible horizontal category menu, scrollable on small screens. Public heading scale is 52/30/23/19/16/14 px on desktop and scales down on mobile. Category and search listings use three thumbnail cards per row on desktop and two on mobile, with title, date and byline; shorts categories use the same 9:16 thumbnails as homepage shorts. Scroll-reveal runs once as below-fold cards enter the viewport, with no hidden content if JS is unavailable and reduced-motion support. Every category uses independently configurable category_top, category_middle and category_bottom_1/2/3 slots; enabled by default for previously saved designs, actual campaigns are selected in Ads and empty live slots hidden. No migration or demo reseed required.

## Collapsible navigation, clean video and expanded demo dataset
Media Lead navigation is collapsed by default with a hamburger button on all screen sizes; it opens an in-flow menu rather than a floating dropdown. The homepage video has no external caption or controls row; sound and pause/play controls are inside the top-right of the panel using the official YouTube IFrame API. Autoplay is muted and visibility-aware; player branding/overlays cannot be guaranteed hidden. Reduced-motion users can start manually. The ticker is larger and homepage section headings use 40px desktop, with 44px supporting lead headlines; card typography remains unchanged. Run `php artisan news:demo` locally to seed up to 100 stable demo article slugs across eight categories without overwriting previous stories or their AI outputs, or changing the existing published layout. Eight existing generated images are reused. Category pages show up to 24 articles. Archived demo articles remain archived. No migration required.

## Drawer navigation and editorial layout refinement
The reference-inspired left drawer opens over a dark backdrop with integrated search, close button and category links. The founder uses the supplied round logo in header, footer, drawer, favicon and newsroom. Homepage shorts are limited to four, use slightly shorter 9:14 thumbnails, and play valid YouTube IDs in-place on click; demo thumbnails without IDs show a notice. Only one short is loaded at a time. Full category listings remain paginated. Featured + list uses one main story and exactly two available supporting stories; spotlight uses two stacked center stories and up to two on either side. Date and author appear on all story cards and headline rows. Reveal duration increased to 850ms. No migration or demo reseed required. Browser tests and real playback verification are still required.

## Nepali and English editions / sharing
Run `php artisan migrate` to backfill the current source hash used to filter approved translations. Nepali is the default URL; `/en`, `/en/category/{slug}`, `/en/search` and `/en/news/{slug}` use only translations approved for the current revision. No automatic AI costs or fallback mixed-language headlines. The header and dates use edition-specific language (Gregorian dates, London time, Nepali digits/months in Nepali mode). The UK feature has three supporting stories; Nepal spotlight columns stretch to align with the centre. Footer has category links, editions and search, no dated copyright or admin link. Article sharing includes Open Graph and X card tags, absolute featured-image URLs, Facebook, WhatsApp, X, LinkedIn and copy/native sharing where supported. Preview appearance depends on external platforms fetching a publicly accessible HTTPS article/image; localhost cannot be crawled. Existing content is preserved. English demo content requires approved translations. No production changes.

Bilingual regression coverage checks the approved-current-source restriction, stale/unapproved translation exclusion, language-aware search and links, and featured image metadata. The tests are included but require local execution. The Nepali date is a localized Gregorian date (not Bikram Sambat). The date remains available in the drawer on narrow screens.

## Reader and publisher upgrades
Run both additive migrations. Culture uses four alternating date/title/image rows. Square spotlight ads: 300 × 300 px; standard banners: recommended 1200 × 120 px. Ad counters record first-party viewport impressions (50% intersection, once per rendered element) and redirect clicks, not unique people or audited commercial metrics. Article views are aggregate page requests, exclude demos, and rank most-read articles; related stories are current-edition same-category stories. Publisher profile configures bilingual About, Team and Contact pages (email link, no contact-form backend) and opt-in automatic translation with a daily attempt limit; run `php artisan schedule:work` for scheduling or `php artisan news:auto-translate` manually. Generated translations remain unapproved. Dedicated Shorts screen manages YouTube-backed article records, with editing in existing newsroom. Sitemaps exclude demos; news sitemap covers past 48 hours and up to 1000 language URLs. Structured data excludes demos. Light/dark preference is saved locally. Query indexes and request-local ad reuse reduce repeated work. Browser/runtime and load tests, real ad fraud protection, consent review and production cache tuning are still required.
