# WordPress migration

Owner-only screen: Newsroom > Administration > WordPress migration. The existing generic JSON manifest importer remains available.

## Source exports

Use the joined latest-10/latest-100 phpMyAdmin query (ID, post_title, post_content, post_name, post_date_gmt, author, metadata JSON array, categories_and_tags JSON array, comments JSON array, featured_image). Export the query results as JSON, or CSV with column names, comma delimiter, double quotes and UTF-8. Raw JSON row arrays and phpMyAdmin table envelopes are supported.

Alternatively export the relevant WordPress tables with data (posts, postmeta, terms, term_taxonomy, term_relationships, users display names, comments, yoast_primary_term, yoast_indexable, statistics_historical) as a phpMyAdmin SQL dump using complete INSERT statements and column names. Prefix is detected. SQL is parsed, never executed. Structure-only exports cannot import any records. Do not export confidential data: omit users password hashes, email addresses, settings/options, sessions, visitor logs and plugin secrets. Only display names, public approved ordinary comments and allowlisted metadata are retained. SQL/JSON table exports must have a single consistent prefix. Nonstandard SQL (e.g. INSERT SELECT, expressions, compressed files, different SQL escape modes) is unsupported.

For a large archive, export disjoint batches by publication date/ID and upload each batch. Select All in this export to import every public published post present in the file. Maximum 32 MB source file, 10,000 selected articles per upload, 2 MB individual source body. The same legacy ID/slug/source is skipped on reimport; collisions block preview/commit. Do not combine different legacy sites with overlapping IDs in the same target publisher.

## Media

Export the matching WordPress uploads files using cPanel File Manager, not just SQL. ZIP the required files (24 MB per web upload) with paths like 2025/11/photo.jpg or wp-content/uploads/2025/11/photo.jpg. Original media references must resolve to these paths. Only JPEG/PNG/WebP, up to 10 MB and 30 megapixels each; no external downloads, no filesystem extraction. Missing images block import unless explicitly permitted. Original image references are retained in private migration metadata where resolvable. Inline images are attached to the article in source order with approximate paragraph positions; review article layout. Additional categories and tags are retained privately; one primary category is mapped (Yoast primary category if present, otherwise lowest category ID). Category labels are not automatically translated. Non-ASCII/empty slugs get wp-ID fallback; original slug and permalink retained where supplied. Existing /archives/{legacy} redirect supports numeric legacy IDs, but arbitrary old URL redirects require a separate mapping.

## Preview and commit

1. Take a verified backup and isolate staging. Select 10, 100, 1000 or All in this export.
2. Choose language fallback (Nepali or English), optional ZIP, and draft or published staging pilot. Publication is blocked outside DEPLOYMENT_ROLE=staging.
3. Validate and preview. Review counts, missing images and conflicts. No article rows are created until Start import.
4. Start import. Browser processes five articles per request, each article and progress atomically committed. Leaving the page stops new requests; reopen history and continue. Cancel discards unprocessed payload but does not delete committed articles.
5. Review articles, bylines, dates, images and comments. Comments imported as pending with display-only legacy identities (cannot sign in); manually approve parents before replies. Original comment IDs and parent IDs are preserved. Missing parents, cycles or excessive depth become roots. Private email/IP fields are never stored. Automatic screening/notification ignores imported comments.
6. Reconcile counts against source. Imported views use explicit numeric post view metadata only; historical statistics are retained privately when available, not assumed to be equivalent. Shares are not fabricated; separate share-statistics tables are not imported. No AI translation is generated automatically.

Original HTML is sanitized to the platform's supported editor blocks; unsupported embeds/shortcodes may need manual review. This is a migration of editorial content, not a WordPress clone or plugin migration. Raw uploads are not retained; normalized preview payloads are encrypted in the database and removed on completion or cancellation. ZIP files are stored privately until completion or cancellation. Cancel abandoned jobs to remove their payload and ZIP. Reports remain in the import history. Test with the actual source data before full migration.

## Server-side bulk archive migration

For gigabyte-scale sources, restore the original MySQL/MariaDB backup to a separate, isolated source database. Never restore WordPress SQL into the application PostgreSQL database. Copy the matching wp-content/uploads directory to a private mounted volume, preserving relative paths. Use a SELECT-only source account and private connectivity. Supply WP_MIGRATION_DSN (mysql:host=...;dbname=...;charset=utf8mb4), WP_MIGRATION_USER and WP_MIGRATION_PASSWORD as temporary protected process environment variables; do not commit credentials. Run from the application container with the persistent private storage volume mounted. Freeze the source snapshot.

Example (substitute real target hostname, owner, prefix and mount):

    php artisan news:wordpress-bulk --domain=staging.example.test --owner=owner@example.test --source-id=archive-2026-12 --prefix=wp_ --media-root=/migration/uploads --batch=20 --max-batches=1

Dry-run is default and does not create articles or import jobs. Remove --max-batches to check the full source. Add --execute to commit. Rerun with the same source ID and options after interruption; an atomic checkpoint in the publisher's private persistent storage resumes pending jobs and records the original maximum public post ID. Use one migration process per source/publisher on the same storage volume. An existing completed legacy ID is skipped. Use a new explicit source ID for a later snapshot and duplicate checks will still apply. Missing images or collisions block a batch without advancing the cursor. --publish is staging-only; otherwise records are drafts. No missing-media bypass in the bulk command. Temporary media ZIPs are built for individual batches and never uploaded through HTTP. Individual existing media validation limits still apply. Use smaller batches if needed and ensure sufficient free disk space. Raw credentials and plugin secrets are not copied into the target. Back up and verify source/target counts and media before production cutover.
