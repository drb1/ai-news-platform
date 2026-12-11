# Archive runner (bounded operator mode)

The runner is not enabled by deployment and does not schedule itself. It uses the existing central gateway allowance and does not auto-apply results. It captures an explicit per-run category allowlist, archive high-water mark, model, source IDs, cursor and provider cost estimate. All figures are integer millionths of USD, not GBP. Rates are millionths of USD per million tokens: for example 250000 and 2000000 represent $0.25/$2.00. Verify current provider rates and exchange rate before creating a run.

Example (replace owner/domain/allowed slugs with actual values):
    php artisan news:category-archive create --domain=example.com --owner=owner@example.com --confirm-domain=example.com --allow=news --allow=politics --budget-microusd=1000000 --input-rate=250000 --output-rate=2000000
    php artisan news:category-archive run --domain=example.com --owner=owner@example.com --confirm-domain=example.com --run=UUID --groups=1
    php artisan news:category-archive status --domain=example.com --owner=owner@example.com --run=UUID

The create call is free. Each run invocation performs at most 10 groups of at most 10 articles. It stops before exhausting the estimated cost allowance or current gateway unit allowance. Budget reservation uses request UTF-8 bytes plus framing headroom and maximum 12000 output tokens; recorded provider usage settles successful groups. This is a conservative estimate, not a guaranteed provider invoice cap: provider rates, taxes, exchange rates and overhead may vary. Unknown outcomes retain the outstanding reservation. Never rerun a blocked group automatically. Reconcile only if the existing group is in review with recorded usage, using the same arguments and action reconcile. Other uncertain states need operator investigation.

Actions pause, resume and close require domain confirmation. Pause stops further groups but does not interrupt an already submitted provider request. Existing classification status/apply/rollback remains the separate review workflow. No legacy categories should be deleted before review/rollback is complete.

Remaining before unattended processing: automatic scheduling, permanent publisher import policy and enforcement across all import paths, integration tests for state transitions, recovery for groups with missing/uncertain provider results, dedicated gateway migration allowance. The runner respects existing gateway limits and is not a separate billing mode. Do not start a full archive until these safeguards and classification accuracy have been validated.
