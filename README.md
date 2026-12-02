# AI News Platform — Phase 2A (multi-tenant foundation)

Independent development branch of London Nepal News prototype. No production changes. This is a **fresh database prototype**; the original initial migration is intentionally replaced. Do not run these migrations against an existing Phase 1 or WordPress database. A backfill/import migration is a separate task. Keep backups.

## Run locally
Requires Composer, PHP 8.4 with Laravel extensions (including mbstring, PDO driver, XML, curl), SQLite or PostgreSQL/MySQL. Laravel dependencies are not included.

```sh
composer install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan lnn:create-editor editor@example.com
php artisan serve
```

Use exactly the hostname in APP_URL (default `127.0.0.1`); unknown hosts return 404. Seed creates the founding publisher and complimentary licence. Never run the founder seed automatically on untrusted customer installations. Set APP_DEBUG=false and a unique APP_KEY in production. Public site `/`, login `/login`, newsroom `/newsroom`.

Provision a separate publisher (operator CLI only):

```sh
php artisan platform:provision example example.test 'Example News' --kind=lifetime
php artisan lnn:create-editor owner@example.test --domain=example.test
```

Set local DNS/hosts and serve the same application on the configured host. In real deployments verify domain ownership before provisioning, configure TLS and allowlisted hosts at the proxy, and avoid sharing cookies across unrelated publishers. `--kind=subscription --days=365` grants a fixed-term licence; `--kind=complimentary` grants a non-expiring licence. Operator-created customer licences have AI disabled until billing is ready. CLI does not collect payment. Each new organisation initially gets one website and a basic category. Plans are database records, not fixed public prices. Seat limits count membership seats across organisation websites. No self-service site creation or licence transfer yet.

## Current implementation
- Organisation, website, membership, plan, licence and AI operation log models.
- Exact hostname resolution, tenant-specific slug/legacy ID uniqueness, fail-closed ORM scopes, composite foreign keys for article/category/output relationships.
- Website-specific editor membership; global user account identity; tenant-prefixed paths and locks for new media/AI.
- Independent licence type, validity, update and hosting expiry fields; CMS entitlement check. Expired subscription blocks newsroom writes; existing public articles remain available. Hosting/update dates are recorded, not enforced yet.
- Lifetime licence has no fixed expiry; it does not grant free hosting, unlimited AI or paid upgrades. Complimentary founding publisher can use shared provider keys; other licence types deny AI for now. AI usage log tracks operation attempts, not provider invoices or credits.
- Existing four AI features and manual approval preserved. Provider calls remain synchronous; Azure audio is currently stored on the local private disk. Generated assets remain tied to original content hash.
- Minimal per-site name and tagline, not a full theme engine. Existing Phase 1 layout remains.

## Next milestones (not implemented)
1. Super admin UI and audited operator actions; verified domain onboarding, seat/site limits for all provisioning routes.
2. Separate software, managed hosting and update entitlements; subscription invoices and webhook idempotency; configurable regional pricing; credit ledger with atomic reservation and reconciliation; encrypted per-tenant BYOK; provider usage metering and quotas.
3. Queue jobs with explicit tenant context and idempotency, Redis, S3-compatible private storage, signed delivery, rate limiting, backups and load tests. No cross-tenant shared cache without keys.
4. Self-hosted distribution: signed licence manifests, offline/grace validation and safe update channels. No remote kill switch for perpetual licences. Customer-owned storage/keys; clarify support terms.
5. WordPress migration preserving legacy URLs, media credits and publication history; staging tests before domain switch.

## Validation
Run `php artisan test` or `vendor/bin/phpunit` after installing dependencies. Includes prior editorial workflow tests and additional tenant isolation, same-slug and expired-licence tests. In the authoring environment Composer, mbstring, PDO database drivers and XML extensions were unavailable; PHP syntax checking only was performed. Tests have not been executed. Not production-ready; do not provision paying customers until security, billing and deployment tests are complete.
