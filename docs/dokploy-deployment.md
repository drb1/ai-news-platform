# Dokploy deployment: London Nepal News
Deploy this repository separately from any existing NepalUK.com application. First use an isolated staging database, storage volume and test hostname, even when running on the production VPS. Only promote main once both Quality gate and Container smoke test pass and live acceptance is complete.

## Prepare
- Connect the private GitHub repository drb1/ai-news-platform in Dokploy. Create a new Application with branch staging, Dockerfile build type, Dockerfile path Dockerfile, build context repository root and container port 80. Disable auto deploy until acceptance.
- Create a separate PostgreSQL 16+ service/database and restricted application login; do not use or expose Dokploy's internal database. Configure network access from the application only and use the database's internal DNS name and port 5432. Store database credentials in Dokploy, not Git. Configure backups before production.
- Configure persistent storage mounted at /var/www/html/storage/app. This contains private uploaded media and audio. For migration from an existing installation, preserve the source APP_KEY and copy private storage with appropriate permissions; do not share the live application's writable volume.
- Choose publisher and platform-admin hostnames that differ; add Cloudflare DNS records pointing to the VPS. Use valid HTTPS via Dokploy/Traefik and Cloudflare Full (strict) once origin TLS is ready. Configure each hostname to port 80. Restrict the staging hostname and platform-admin via access controls; prevent indexing test content. Set TRUSTED_PROXIES to the actual internal reverse proxy IPs or CIDRs, not arbitrary public clients.

## Environment
Set in Dokploy (replace placeholders; never commit actual secrets):

```dotenv
APP_NAME="London Nepal News"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR-PUBLISHER-HOST
PLATFORM_ADMIN_HOST=YOUR-ADMIN-HOST
APP_KEY=base64:YOUR_PERSISTENT_KEY
TRUSTED_PROXIES=YOUR_INTERNAL_PROXY_CIDR
DB_CONNECTION=pgsql
DB_HOST=YOUR_INTERNAL_POSTGRES_HOST
DB_PORT=5432
DB_DATABASE=news_platform
DB_USERNAME=news_platform
DB_PASSWORD=YOUR_DATABASE_PASSWORD
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_COOKIE=lnn_staging_session
CACHE_STORE=file
QUEUE_CONNECTION=database
LOG_CHANNEL=stderr
DEMO_AI_ENABLED=false
VECTOR_BACKEND=local
SEMANTIC_SEARCH_ENABLED=false
RECAPTCHA_ENABLED=false
RUN_MIGRATIONS=true
```

Generate a new key for a completely fresh environment only, e.g. `openssl rand -base64 32` and prefix it with `base64:`. Preserve an existing key when transferring data. Set SMTP and provider credentials privately after initial checks, and configure reCAPTCHA for public access. Register the exact HTTPS Google/Facebook callback URLs, and configure publisher credentials for the correct host.

## First deployment
1. Deploy the Application. The image builds the JS/fonts and Composer dependencies. Apache serves only public/. RUN_MIGRATIONS=true applies pending migrations during startup, never seeds or drops data. Use only an isolated empty target for first deployment. For subsequent upgrades set RUN_MIGRATIONS=false until verified backups and migration review are complete, then run the migration in a controlled maintenance window.
2. For a completely fresh test environment only, run in the application terminal:
```sh
php artisan migrate:status
php artisan db:seed --force
php artisan lnn:create-editor YOUR_EDITOR_EMAIL
php artisan platform:create-admin YOUR_SEPARATE_ADMIN_EMAIL
supervisorctl status
php artisan schedule:list
```
For transferred data do not seed. Follow docs/database-upgrade.md for the SQLite transfer and preserve APP_KEY and media files. The source database and target must have identical migration sets. Update the founder's registered hostname in a controlled migration if moving environments; APP_URL alone does not change an existing website domain.
3. Disable RUN_MIGRATIONS after initial setup. Keep one app replica initially because scheduler, local cache and media storage are colocated. Ensure that the news-ai and scheduler supervisor processes are RUNNING and the queue and scheduling tests pass.

## Acceptance and rollback
Verify both languages, headline wrapping on desktop/mobile, publisher/editor/reader login and password reset, Tiptap editor and draft recovery, image uploads/gallery, AI queue/translation/approval, scheduling, advertisements, newsletter confirmation/unsubscribe, OAuth, sitemap, robots, tenancy separation, backup restore and HTTPS. Do not enable paid AI or public traffic before verifying credentials, limits and authorization. Use test accounts and draft/test articles. Keep a known-good image/commit, database backup and storage snapshot. Roll back code and compatible database state together; never blindly roll back migrations or erase a live database. The container has not been validated on the actual server; the smoke workflow tests it against a disposable database. Lockfiles must be generated and committed after successful installs for reproducible release builds.
