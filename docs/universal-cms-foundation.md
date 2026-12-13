# Universal CMS foundation (central hosting pilot)

Existing sites retain website_type=news. No article, route, category, licence, billing plan or storage arrangement is migrated or converted. A new central website may be explicitly created using the website category selector. This release supports business, blog, education, travel, community, professional services and directory content presets. The existing news CMS remains a specialised solution.

The website workspace includes tenant-scoped content entries, English/Nepali editions (manually authored), ordered structured sections, media-library references, basic SEO descriptions, three visual themes, page navigation and industry collections. Draft and published JSON snapshots are separate. Existing type/slug/locale identifiers are immutable, with optimistic revision checks. Publishing is explicit. Contact forms are disabled by default and inherit CSRF, CAPTCHA and throttling. Owner access is required to view enquiries or change theme/contact configuration.

## Pilot workflow
1. Deploy only after CI and review; apply the additive migration.
2. Create a new local central website via platform admin, selecting Business & Corporate or another non-news category. Assign an existing CMS plan and owner using the normal provisioning workflow.
3. Complete DNS/TLS verification and activation. Log in to /newsroom as the owner.
4. Create and publish a Page with slug home in English. Create its Nepali edition separately. Add other pages and enable navigation for them. Add industry entries and publish after review.
5. Select theme. Configure privacy notice, CAPTCHA and contact handling before enabling enquiries.
6. Confirm public pages and sitemap, access isolation, image rendering and backup/restore acceptance before offering a customer-facing pilot.

## Scope boundaries
This is a foundation, not a completed twelve-phase universal platform. The section editor supports ordering controls, with an illustrative live preview, not a full drag-and-drop canvas, arbitrary HTML/CSS, or a rich editor with revision history. Industry fields are predefined; arbitrary field schemas and relationships are not yet supported. Translation is manual. Gateway-enabled editors can generate one reviewable website-page suggestion, using the existing metered editorial AI service. There is no automatic publication or new free AI entitlement. Existing WordPress news import remains unchanged; universal import, marketplace, e-commerce, payment/booking fulfilment and complete AI-generated websites are not included. Non-news remote provisioning and tenant relocation fail closed pending identity, media and data-remapping support. Full-database backup includes these tables; a populated universal-site restoration test is still required. Do not advertise unverified functionality or modify the existing commercial catalogue.
