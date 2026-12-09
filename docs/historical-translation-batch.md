# Historical translation batches

Disabled by default: AI_BATCH_ENABLED=false. Apply the additive migration in a controlled staging deployment first. Supports direct BYOK and complimentary platform licences only, not gateway or prepaid billing. No automatic scheduler or paid retry. The existing daily attempt/translation/token limits apply; token reservation uses UTF-8 request bytes plus framing allowance and maximum output tokens, not a guaranteed provider cost quote. The existing staging cap of 80 distinct articles remains in force. Set provider spending controls separately. Only clean imported WordPress content is eligible. Source text is sent to OpenAI; confirm publisher authority and data retention requirements before enabling.

Commands (replace domain and owner with exact publisher values):
- php artisan news:translation-batch preview --domain=example.test --owner=owner@example.test --limit=10
- php artisan news:translation-batch submit --domain=example.test --owner=owner@example.test --limit=10 --confirm-domain=example.test
- php artisan news:translation-batch status --domain=example.test --owner=owner@example.test
- php artisan news:translation-batch collect --domain=example.test --owner=owner@example.test --group=GROUP_UUID --confirm-domain=example.test

Preview is read-only and does not reserve staging slots. Actual submission rechecks budgets. Advance using --after and next_after; inspect skipped or oversized records manually. One active group per publisher; cap 100 requests per group. A zero selection may mean exhausted budget, not completed archive. The normal automatic translation job excludes any existing attempt on the same source hash; manual generation is blocked while a batch is active.

If provider create returns an uncertain response, inspect OpenAI Batches in the original project using metadata archive_group and website_id; do NOT resubmit. Supply --provider-batch=batch_ID to collect after identifying the exact matching batch. The input file ID and metadata are checked. If only batch_reserved rows exist, no paid create call was reached: after confirming no operator is running, abandon-reserved with the group and confirmation marks them failed without retry. If an unresolved batch_submitting group has no provider batch, investigate with the provider before any manual database intervention. Never rotate the original credential or relocate the publisher while a batch is active; resolve first.

Collect reads terminal output and error files, matches usage IDs, rejects unknown or duplicate IDs, verifies the source hash and revision, and reconstructs the source DOM. Results are unapproved AI Studio drafts; no article status is changed. Missing, failed, stale and invalid results are not retried automatically. Billing estimates remain reserved for unknown usage. OpenAI file cleanup and retention must be managed in the provider project; no provider files are automatically deleted.

Acceptance: disposable DB, fake HTTP tests, staging 10-article pilot, review English layout and inline images, compare provider usage to budget, then explicitly approve production batches. No production requests or deployment are implied by this implementation.
