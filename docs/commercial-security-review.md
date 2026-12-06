# Commercial security review — first pass
Scope: merged phases 11–18 and the central customer/payment/hosting boundaries. Source review and new automated regression cases; not a penetration test or full production security certification.

## Confirmed issues addressed
- Administrator session validation depended on MFA being enabled. Login now records the authenticated administrator ID and session version, and every protected admin request validates both regardless of MFA mode. Old sessions without the stamp require fresh login. MFA configuration remains unchanged.
- Customer session stamp previously contained only a version. Bind it to customer ID as well; stale pre-release sessions require login. At checkout/order creation recheck active account and session version within the payment/order transaction.
- Cart review nonce was not invalidated after cart changes, and server-side price changes could alter a reviewed order. Invalidate on changes and compare the exact reviewed price/quantity/product/interval snapshot under lock before submission.
- Checkout creation could overwrite reconciliation state after a delayed API response. Use conditional state transition; enforce checkout attempt type and verify expiration mode, unpaid status, amount and currency before allowing a retry.
- Recurring mandates could resume after an operator reverted a price/schedule or re-enabled/reset an account. Revoke existing authorisations on account reset/disable, explicit schedule/price/allocation changes, allocation release and publisher relocation/return. Require fresh consent. Finish setup only while the original agreed future billing date remains valid. Validate statement period and stored Stripe references before scheduled collection.
- Password recovery deleted database sessions by a bare numeric user_id, which is shared across unrelated account tables. Rely on guard-specific version checks instead.
- Add no-store, no-referrer, frame denial, no-sniff and restrictive frame/base/object policy for platform pages. Do not initialise third-party CAPTCHA scripts on protected customer pages; unauthenticated login/setup retains existing CAPTCHA and rate limits. Prevent known secret form fields being flashed into old input.
- Correct shared statement generator's count to reflect actual inserts, not merely an eligible charge.
 
## Tests
CommercialSecurityAuditTest: real platform login and revocation without MFA, customer session identity isolation, quote change refusal, recurring mandate revocation, and foreign/stale checkout refusal without external requests.
HostingPaymentFailureTest: ambiguous provider response blocks retry, live manual settlement guard, invalid signature/time/mode/amount/unpaid expiration, valid expiry and retry, idempotent expired event.
Retain existing SQLite/PostgreSQL tenant, billing, migration, backup, quota and payment tests, dependency audits and smoke tests.

## Production release gates and limitations
This review does not certify all code paths or infrastructure. Existing payment attempts already submitted cannot be recalled by revoking authorisation. Confirm actual Stripe webhooks, failed-card/SCA/reconciliation behavior, session and key rotation on our isolated infrastructure. Never enable real billing or VPS provisioning on the old client-owned server. Require secure host-only session cookies, HTTPS, explicit trusted proxy ranges, independent admin MFA in production (not automatically enabled by this change), encrypted backups, private storage, verified domain separation, non-root service processes, resource limits and external monitoring. Perform manual two-tenant isolation, browser/CSRF/XSS and access-control testing, independent penetration testing and realistic load/concurrency/recovery tests. The LiquidServers adapter and true provider lifecycle remain blocked on verified documentation. No production settings, keys, payment charges or external infrastructure were modified.
