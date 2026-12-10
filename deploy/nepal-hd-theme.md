# Nepal News HD template
The new province-first template is selectable in the existing design editor. It does not change any publisher's published settings until that publisher saves and publishes the template. Use a separate staging publisher and owner.

1. Create categories with slugs nepal, politics, business, sports, world, technology, health, culture, entertainment, travel, koshi, madhesh, bagmati, gandaki, lumbini, karnali, sudurpashchim. The last seven are mapped automatically, or can be mapped to other existing tenant categories in Design. Articles can have additional province categories.
2. Select Nepal News HD — province-first portal in Design & branding, set accent #e8172d and header #113e68, upload the supplied logo through the existing logo upload and use original shape. Set timezone Asia/Kathmandu on the publisher profile. Configure menu order, optionally add HTTPS live TV and e-paper URLs.
3. Save draft, preview, publish. The province-first homepage has a fixed section order, independent of the generic homepage builder; topic sections appear only when matching categories contain published stories. The topic strip links to configured categories, not actual trending tags. Shared footer, article tools, category/search pages and ads are retained. The homepage uses home_top, home_between and home_bottom.
4. Import or publish verified real articles separately. No starter articles, images or WordPress executable code are installed. Images must be uploaded through the tenant media library with appropriate attribution.
5. Verify mobile/desktop, dark/light mode, both languages, province links and article pages, then compare both publisher hosts under load. CI and browser verification are required before live domain cutover.

No schema migrations or environment changes. Existing publisher templates retain their existing rendering. Province/category feeds use the shared candidate cache with tenant scope and live visibility validation.
