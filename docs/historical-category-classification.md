# Historical category classification (operator pilot)

This central gateway-only command does not use the historical translation batch API. Each synchronous group contains at most ten articles, with gateway units and configured price charged per article. The command never changes article content, publication status, URL or media. No provider requests occur on preview/status/apply/rollback. A classify call requires an explicit input byte ceiling and domain confirmation; the gateway monthly/daily units and financial controls remain enforced. A byte ceiling is not a monetary or token guarantee. Do not run a full archive until a separate approved migration budget and accuracy review are in place.

Use the exact publisher owner email and existing category slugs. Example (replace domain/owner/slugs with actual values):

    php artisan news:category-batch preview --domain=example.com --owner=owner@example.com --allow=news --allow=uk-news --allow=politics --limit=10
    php artisan news:category-batch classify --domain=example.com --owner=owner@example.com --confirm-domain=example.com --allow=news --allow=uk-news --allow=politics --limit=10 --max-input-bytes=60000
    php artisan news:category-batch status --domain=example.com --owner=owner@example.com --group=GROUP_UUID
    php artisan news:category-batch apply --domain=example.com --owner=owner@example.com --confirm-domain=example.com --group=GROUP_UUID
    php artisan news:category-batch rollback --domain=example.com --owner=owner@example.com --confirm-domain=example.com --group=GROUP_UUID

Review every proposed assignment before applying a pilot group. Ambiguous results are skipped and require manual review. Use --after with the previous next_after to advance; optional --source accepts repeated primary category IDs. The durable group snapshot preserves original category assignments and rejects stale article state. Overlapping existing groups are rejected, including uncertain submissions. Do not resubmit uncertain groups; inspect gateway request records by group UUID and reconcile manually. Rollback requires the original category rows to still exist: do not delete obsolete categories until the review and recovery window is finished.

The initial release is a CLI pilot, not an unattended full-archive job. The approved allowlist is explicit per group, not yet a persisted publisher policy. WordPress import policy, permanent allowlist management, dedicated provider spend caps, asynchronous processing, automatic reconciliation and newsroom UI are follow-up work.
