# P0 release runbook

## Isolation and launch gates

Existing Dokploy instance remains staging. Set DEPLOYMENT_ROLE=staging, APP_ENV=production, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, SESSION_ENCRYPT=true, PLATFORM_MFA_REQUIRED=true, DEMO_AI_ENABLED=false. Do not set SESSION_DOMAIN. Staging is always noindex. Restrict access at the proxy (robots.txt is not access control).

Create a separate Dokploy production app from main, a NEW PostgreSQL service/database and dedicated role, separate storage/app volume, separate cache/session namespace, unique hostnames and separate APP_KEY for a fresh installation. If restoring an encrypted database copy, preserve the original APP_KEY until planned rotation. Never share writable volumes or DB credentials. Disable auto-deploy on production until acceptance. Set DEPLOYMENT_ROLE=production only after approval. The configuration flag does not prove physical isolation. Back up the Dokploy environment configuration (including SMTP/provider credentials, deployment networking and domain configuration) separately in a restricted encrypted secret store; the data archive contains only the application key, DB and media. Verify with Dokploy resource/volume IDs and database identity without exposing secrets.

Run php artisan platform:release-check in each environment. Check both GitHub CI workflows, real browser/provider tests and the operational gates below. No destructive migrations or seeding of existing databases.

## Administrator MFA

Production-mode admin accounts require a time-based authenticator by default. An explicit PLATFORM_MFA_REQUIRED=false disables the challenge, including in APP_ENV=production. This is intended for controlled testing; keep MFA enabled before a public launch. The release check still reports disabled MFA as a launch blocker. Existing enrollment is retained so MFA can be re-enabled without resetting the authenticator. Sign out, sign in with password, manually add the displayed setup key to an authenticator app (6 digits, 30 seconds), enter current password and code. Subsequent logins need a new code. Do not share the setup key. Password reset does not disable MFA. If locked out, trusted server operator can use php artisan platform:reset-mfa ADMIN_EMAIL --confirm interactively. This revokes verified sessions and reset tokens. For a public production deployment, use operator recovery rather than disabling MFA. Restrict server access, synchronize clocks and keep emergency server access secure.

## Legacy import

The actual legacy NepalUK database/export schema has not been supplied; this importer accepts an explicit version 1 JSON interchange manifest instead of guessing column names or connecting directly to a live legacy database. Export only owned/authorized news and images. Each batch has 1–1000 articles, up to 50 MB JSON. Stage images in a local directory, no network downloads, path traversal or foreign media IDs. Example:

```json
{"version":1,"articles":[{"legacy_id":123,"slug":"example-news","title":"Example headline","body":"<p>Example article.</p>","body_format":"html","source_language":"en","category_slug":"uk","category_ne":"बेलायत","category_en":"UK","published_at":"2025-05-01T10:00:00+01:00","author_name":"Original journalist","image":"2025/example.jpg","image_credit":"Original photographer","views":0,"share_actions":0}]}
```

Optional: seo_description, youtube_id, is_short, translation object with title/body/body_format. Translation is imported as unapproved output. HTML is sanitized; inline legacy HTML images are stripped and need a separately mapped media import. Slugs must be ASCII URL-safe. Existing legacy ID with same slug is skipped; conflicting IDs/slugs abort. Existing categories retain names. Publication dates preserved in UTC. Drafts by default; --publish only on explicitly classified staging. Only real historical views/shares. Import never deletes or overwrites existing records. The source export adapter and full old URL mapping must be validated against actual data; /archives/{legacy} is supported.

```sh
php artisan news:import-legacy --domain=lnn.sites.drb.codes --owner=OWNER_EMAIL --manifest=/secure/export.json --media-root=/secure/media
# After reviewing the dry-run and creating a backup:
php artisan news:import-legacy --domain=lnn.sites.drb.codes --owner=OWNER_EMAIL --manifest=/secure/export.json --media-root=/secure/media --execute
```

Use --publish in both commands only for a controlled published pilot. Each batch is transactional; files written by a failed batch are cleaned up. Restore a pre-import backup to roll back a completed batch (reconcile any newer edits first). No bulk delete command. Start with 50 representative articles.

## Automated encrypted backups and restore rehearsal

Host tools: Docker CLI, age, flock, tar, sha256sum, openssl. Use root-owned private directories and an age public recipient. Keep the private decryption identity off the application server where practical. The backup contains confidential DB, media and APP_KEY. Never send it to chat or GitHub.

Copy deploy/backup.sh to a protected operator path; set APP_CONTAINER and DB_CONTAINER to exact current Docker container names, BACKUP_DIR outside application volume, AGE_RECIPIENT. Run bash backup.sh manually first. It checks the configured DB and matching DB container IP, refuses an already-maintained app, stops web/worker/scheduler during capture, then restarts services and exits maintenance even on error. Schedule the wrapper using deploy/backup.cron.example; run in a maintenance window, never during deployment, and verify successful exit and external uptime. If interrupted by host failure, inspect supervisorctl status and artisan up manually. This requires a single app instance; quiesce all other writers before running. Use a separately managed encrypted offsite copy with retention and failure alerts. Do not automatically delete the only backup.

On a trusted isolated restore host, install the matching trusted PostgreSQL image, set BACKUP_FILE and AGE_IDENTITY, run bash deploy/verify-backup.sh. It checks integrity, actually restores PostgreSQL into a disposable isolated container, extracts media and validates file references. It never overwrites live DB. Record dated output, archive digest and restore time. Follow with a separate isolated application restore using matching APP_KEY, disable outbound providers/queue/scheduler and indexing, then verify article counts, images, sign-ins, both editions and recovery. Restore scripts do not provision Dokploy or offsite services. The operator must actually run the drill before launch.

## Acceptance evidence

- Green quality gate (SQLite/PostgreSQL/Chromium), container smoke.
- Actual staging vs production DB/volume separation and network restrictions.
- MFA enrollment and recovery tested.
- Daily encrypted backup successful, offsite copy, isolated restore test passed.
- Legacy export schema mapped, dry run and representative import reconciled.
- Cross-tenant tests and manual second-publisher checks.
- No public launch until all above are evidenced.
