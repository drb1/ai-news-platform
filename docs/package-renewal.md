# Combined package renewal (first increment)

Disabled by default. On a verified central production deployment, with the existing package checkout and signed Stripe webhook enabled, set BILLING_PACKAGE_RENEWAL_ENABLED=true only after integration tests. No saved card or off-session charge is made by this increment.

A customer with a fulfilled, paid self-service local hosted package can review and confirm a single renewal in Cart & orders. Software and hosting retain the agreed original prices and matching period; the checkout opens 14 days before the next billing date and closes at the end of that renewal period. Late payment keeps the original period boundaries. Acceptance of the latest customer agreement is required. Changed terms, outstanding separate hosting statements, inactive/suspended sites and payment disputes need manual review.

Renewal uses the existing commercial order, billing order, hosting contract, hosting statement, licence, Stripe webhook, operator alerts and customer outbox. Only a nullable renewal_terms JSON field is added to billing_orders. Signed settlement extends the existing licence, writes one paid hosting statement and advances the existing next_bill_on atomically. Replay cannot extend twice. Pending checkout is resumed; expired verified checkout can be replaced; an uncertain older unbound session must be reconciled by support.

The existing independent hosting billing scheduler excludes organisations with a paid live first-term package even if renewal checkout is disabled. This prevents double billing; operators must not enable new package sales without a renewal or manual billing process. Existing independent hosting and VPS contracts continue to use their own billing path. Any previously issued open hosting invoice must be reconciled before combined renewal.

Existing reconciliation command accepts renewal orders: billing:reconcile-gateway-credit REFERENCE SESSION --organisation=ID --confirm (optionally --adjustments for a paid order). Refunds and disputes on first-term and renewal payments use the same payment review path and require operator approval before restoration.

Not yet included: recurring card mandates, automatic collection or retries, renewal reminders, configurable grace periods, cancellation, upgrade/downgrade, software-only renewals, combined tax invoices and credit notes. Test settlement replay and hosting exclusion, price and period tampering, access control, expired and uncertain sessions, refunds/disputes and concurrency before launch. No deployment is part of this change.
