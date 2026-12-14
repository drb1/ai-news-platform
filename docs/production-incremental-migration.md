# Production incremental WordPress catch-up

Use this operator-only mode after a completed historical import. It is not a second full import. A fresh read-only WordPress source is scanned in bounded ID batches; existing target records are compared by source fingerprints and never updated or deleted. Changed source records, collisions and historical missing IDs are reported for manual review. New records above an explicitly reviewed original source high-water ID can be imported. Unknown/retired categories without a valid redirect and missing or unsupported media are held as drafts, using a reviewed existing fallback category where necessary. The importer does not recreate categories or set its automatic import-translation flag. Other configured AI automations remain independently governed.

## Before running
- Verify the exact publisher and its own fresh source database/export and media directory. Never use another publisher's source. Use an isolated database with SELECT-only credentials and the correct table prefix.
- Identify the original completed import high-water legacy ID from the old snapshot or checkpoint; the maximum surviving target ID is not necessarily the original high-water ID. Do not guess. Missing IDs at or below that baseline are report-only, including older posts that became published later.
- Review a surviving fallback category and owner, and check available disk space and backups. The original staging importer remains unchanged.
- The operator must explicitly confirm the domain; central, active news website, active CMS licence and owner required.

## Commands
First run news:incremental-status --domain=nepal-news-hd.drb.codes for target inventory and saved checkpoint information.

For a preview use news:wordpress-bulk with --production-incremental --incremental --resilient, --domain and matching --confirm-domain, --owner, --source-id, --prefix, --media-root, --baseline-id and --fallback-category. Use --batch=20 and initially --max-batches=1. Do not add --execute to preview. The preview scans only the bounded batches requested and writes no article or job rows; temporary lock/ZIP files may be created. Omit --max-batches or use zero for the full preview.

After reviewing, repeat with --execute to import new entries as drafts, or explicitly add --publish as well to publish only clean new records. Use the same options for every resume; the production checkpoint namespace is separate from historical staging checkpoints. A completed run with --incremental starts a new reconciliation round. The original baseline protects earlier missing IDs; if an operator later intentionally deletes a newly imported record above that baseline, it can be eligible again in a future round. Review the source and baseline before subsequent runs. Existing edited articles, translations, views, comments and category assignments are never overwritten. New source comments remain pending. Existing-source changes are reported, not automatically applied. There is no source deletion synchronisation or scheduled polling.

The owner can inspect WordPress migration history and CSV reports, but production CLI jobs cannot be advanced using the web UI. Use normal newsroom editorial controls to review held drafts. No maintenance mode or worker restart is necessary. This mode does not change domains, DNS, indexing or existing publisher data until explicitly executed.

The live pilot should start with Nepal News HD, not London Nepal News. No production source, final domain or baseline is assumed; all require operator verification.
