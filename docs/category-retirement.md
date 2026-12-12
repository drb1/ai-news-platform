# Category retirement (central publishers)

Use this command for an empty obsolete category whose ID is still present in editorial history. Ordinary deletion remains unchanged. Retirement never edits article revisions, classification snapshots, archive run policies, publication statuses or article content.

1. Verify a current PostgreSQL backup, including the retirement ledger on subsequent backups.
2. Run a preview with the exact publisher owner email and explicit category IDs:
   `php artisan news:retire-categories --domain=publisher.example --owner=owner@example.test --category=12 --category=13`
3. Remove any live primary/additional or draft/published layout references first. Complete/close outstanding archive runs and resolve pending classifications.
4. Optionally pass `--redirect=old-slug:new-slug` for an editorially approved, relevant surviving category on the same site. Without an explicit redirect, a retired category URL returns HTTP 410. The same behaviour applies to the English edition.
5. Stop other writers (workers, scheduler, external bulk/import commands) and enter maintenance mode. Run the identical command with `--execute --confirm-domain=publisher.example`. Check its summary, then resume service and validate both editions.
6. Do not drop the retirement ledger: it preserves the meaning of original category IDs. Revision restore falls back to the article's valid current primary category for a known retired historical primary, omits known retired additional categories, and continues to reject unknown missing categories. Restoration still creates a draft. Classification rollback into retired taxonomy is rejected explicitly.

This initial operator workflow is central-only. Cross-host migration/export/import of retirement ledgers and their historical ID mapping is not implemented in this change; do not move a publisher with retirement history between installations until that support has been reviewed and implemented. No automatic category URL redirect is selected from AI recommendations.
