# Self-service publisher onboarding

This extends existing customer registration, commercial orders, licences, hosting contracts, billing orders, branding and notification delivery. No new tables.

## Enable only after acceptance tests

- `COMMERCIAL_REGISTRATION_ENABLED=true` and a working real mail transport.
- `COMMERCIAL_NOTIFICATIONS_ENABLED=true` (existing scheduled outbox delivery).
- `COMMERCIAL_SIGNUP_ALERT_EMAIL`: operator email.
- `COMMERCIAL_TELEGRAM_ENABLED=true`, `COMMERCIAL_TELEGRAM_BOT_TOKEN`, `COMMERCIAL_TELEGRAM_CHAT_ID` (private chat ID), optional `COMMERCIAL_TELEGRAM_DAILY_LIMIT=100`. Create a bot using @BotFather and send it /start. Run `php artisan commercial:telegram chats` to identify your chat, then `php artisan commercial:telegram test --confirm`. Store the bot token only in deployment settings. No paid broadcasts. Existing notice delivery runs every minute; daily excess waits until the next day. Unknown sends require review.
- Keep `COMMERCIAL_SELF_SERVICE_ENABLED=false`, `COMMERCIAL_SELF_SERVICE_WILDCARD_READY=false` and `BILLING_PACKAGE_LIVE_ENABLED=false` until test acceptance. The wildcard flag is an operator attestation: validate DNS, wildcard routing, certificates, persistent local media, backups, capacity and public/admin domain separation before enabling. Configure current published terms and catalogue.
- Live checkout additionally requires production deployment role, real Stripe secret and webhook secret, sandbox disabled, and existing signed webhook at /platform-admin/stripe/webhook on the central admin host. Include checkout completion/expiry and refund/dispute events. Preserve settlement access when stopping sales with the existing settlement flag.
- First-term checkout is one-time payment. Matching monthly or annual software/hosting periods, GBP, managed local storage, platform subdomain only. No recurring card mandate or automatic software renewal is created.
- Custom domains/independent servers/cloud storage/lifetime packages stay in reviewed setup. Internal domain availability is not registrar availability or proof of ownership; DNS TXT verification and routing/TLS confirmation are separate.
- Customer identity is linked to the existing owner account via verified email; do not auto-link an existing unrelated newsroom identity.
- Existing checkout sessions can be resumed; expired sessions can be retried on the same inactive publisher if the quote and agreement are still current. Unknown session identity requires operator reconciliation. The original payment and order records remain intact. Refund/dispute exposure suspends a paid combined package pending operator review.
- The initial paid hosting statement is recorded, and the next billing date advances to the next period. Software renewal, package invoice/credit notes, abandoned setup cleanup and production operational verification remain launch gates.

## Acceptance

Run migrations and tests in an isolated environment. Verify a unique signup queues one email and one Telegram notification, repeat signup does not create duplicates, verification and welcome instructions work, a duplicate domain is rejected, cross-account setup/branding actions fail, an unpaid/abandoned checkout cannot activate a site, verified payment activates once, the first hosting period is not billed twice, the newsroom setup email works, and refund/dispute handling suspends access. Verify custom domain TXT and TLS separately. Never use production credentials in automated tests.

## Combined package renewals

- Keep `COMMERCIAL_PACKAGE_RENEWALS_ENABLED=false` and `COMMERCIAL_PACKAGE_EXPIRY_ENFORCED=false` until isolated acceptance. The default public website grace period is seven days (`COMMERCIAL_PACKAGE_GRACE_DAYS=7`). Licence expiry already restricts licensed functions; the public-site pause is a distinct opt-in.
- `commercial:maintain-renewals` runs hourly, queues deduplicated due reminders, and optionally pauses overdue managed websites without deleting content. No payment collection is initiated by this scheduler.
- Customers review the exact next term and originally agreed price, accept current terms and pay via the existing Stripe Checkout. Verified settlement extends the same licence, records the hosting portion paid and advances the hosting date. Late renewal covers the original outstanding term, not a new term from payment date. Overlapping statements, altered entitlements, disputed payments, manually suspended websites, independent servers and elapsed whole terms require review.
- Combined packages never enter the ordinary separate hosting statement/mandate workflow. Keep that exclusion even if new sales are disabled.
- Include `payment_intent.payment_failed` in the existing webhook events. Failed card attempts notify the customer and operator without marking a still-open session expired or retrying a charge. Reconcile uncertain sessions; only a verified expired session can be replaced.
- Repeated payments/events must not extend a term twice. A manual website suspension must not be undone by renewal. Verify this and refund/dispute review in integration tests.
- This phase does not create a recurring card mandate, automate upgrades/downgrades or introduce a second subscription engine. Those require explicit consent, agreed effective dates and dedicated integration testing.
