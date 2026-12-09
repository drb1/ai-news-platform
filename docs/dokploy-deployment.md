# Dokploy deployment: AI News Platform
Deploy this repository separately from any existing NepalUK.com application. First use an isolated staging database, storage volume and test hostname, even when running on the production VPS. Only promote main once both Quality gate and Container smoke test pass and live acceptance is complete.

## Prepare
- Connect the private GitHub repository drb1/ai-news-platform in Dokploy. Create a new Application with branch staging, Dockerfile build type, Dockerfile path Dockerfile, build context repository root and container port 80. Disable auto deploy until acceptance.
- Create a separate PostgreSQL 16+ service/database and restricted application login; do not use or expose Dokploy's internal database. Configure network access from the application only and use the database's internal DNS name and port 5432. Store database credentials in Dokploy, not Git. Configure backups before production.
- Configure persistent storage mounted at /var/www/html/storage/app. This contains private uploaded media and audio. For migration from an existing installation, preserve the source APP_KEY and copy private storage with appropriate permissions; do not share the live application's writable volume.
- Choose publisher and platform-admin hostnames that differ; add Cloudflare DNS records pointing to the VPS. Use valid HTTPS via Dokploy/Traefik and Cloudflare Full (strict) once origin TLS is ready. Configure each hostname to port 80. Restrict the staging hostname and platform-admin via access controls; prevent indexing test content. Set TRUSTED_PROXIES to the actual internal reverse proxy IPs or CIDRs, not arbitrary public clients.

## Environment
Set in Dokploy (replace placeholders; never commit actual secrets):

```dotenv
APP_NAME="AI News Platform"
PLATFORM_NAME="AI News Platform"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR-PLATFORM-HOST
PLATFORM_PUBLIC_HOST=YOUR-PLATFORM-HOST
PLATFORM_ADMIN_HOST=YOUR-ADMIN-HOST
PUBLISHER_BASE_DOMAIN=YOUR-PLATFORM-HOST
APP_KEY=base64:YOUR_PERSISTENT_KEY
TRUSTED_PROXIES=YOUR_INTERNAL_PROXY_CIDR
FORCE_HTTPS=true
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
php artisan platform:initialize
php artisan platform:create-admin YOUR_SEPARATE_ADMIN_EMAIL
supervisorctl status
php artisan schedule:list
```
Do not run the local demo seeder for a new platform. Provision publishers from Platform Admin. Set up wildcard DNS and a matching wildcard TLS/router for the managed publisher namespace (see docs/wildcard-publishers.md); managed sites still require explicit activation. Custom sites require TXT ownership verification and manual routing/TLS. For new owner accounts configure SMTP and CAPTCHA before activation; use the publisher password reset form to set their password. Use platform:configure-captcha DOMAIN to set custom-domain CAPTCHA credentials before the first owner login. Managed subdomains may inherit the platform CAPTCHA keys if their hostname is registered with the provider; OAuth credentials remain tenant-specific. For transferred data do not seed. Follow docs/database-upgrade.md for the SQLite transfer and preserve APP_KEY and media files. The source database and target must have identical migration sets. Update the publisher's registered hostname in a controlled migration if moving environments; APP_URL alone does not change an existing website domain.
3. Disable RUN_MIGRATIONS after initial setup. Keep one app replica initially because scheduler, local cache and media storage are colocated. Ensure that the news-ai and scheduler supervisor processes are RUNNING and the queue and scheduling tests pass.

## HTTPS login troubleshooting
Set FORCE_HTTPS=true for HTTPS-only production behind a TLS-terminating reverse proxy. Configure TRUSTED_PROXIES with the actual proxy IP or a restricted dedicated proxy CIDR; wildcard trust is not accepted. Login and recovery form actions are relative to the current hostname; URL generation preserves each publisher host and uses HTTPS. Verify the public admin login form before entering credentials. CAPTCHA still requires valid matching v3 credentials and allowed hostnames. Do not disable TLS or CSRF to diagnose login errors.

## Acceptance and rollback
Verify both languages, headline wrapping on desktop/mobile, publisher/editor/reader login and password reset, Tiptap editor and draft recovery, image uploads/gallery, AI queue/translation/approval, scheduling, advertisements, newsletter confirmation/unsubscribe, OAuth, sitemap, robots, tenancy separation, backup restore and HTTPS. Do not enable paid AI or public traffic before verifying credentials, limits and authorization. Use test accounts and draft/test articles. Keep a known-good image/commit, database backup and storage snapshot. Roll back code and compatible database state together; never blindly roll back migrations or erase a live database. The container has not been validated on the actual server; the smoke workflow tests it against a disposable database. Lockfiles must be generated and committed after successful installs for reproducible release builds.


## Optional runtime Laravel caches

Set LARAVEL_PRODUCTION_CACHE=true in the Application environment only after a successful cached-startup smoke test. The entrypoint generates configuration, route and Blade caches as www-data with a restrictive umask before starting Apache, scheduler and AI worker. The commands are deliberately not run during Docker build, because environment-specific configuration (including credentials) must not be included in the image. The setting defaults to false. No public HTML, article data, sessions or application data cache is cleared or shared by this feature.

Use a fresh container redeploy whenever deployment environment variables change, including disabling this option. Do not persist or share bootstrap/cache or storage/framework/views across releases; only persist the documented media volume. Do not run config:cache, route:cache or view:cache on a serving container with OPcache timestamp validation disabled. On rollback, redeploy the known-good image with LARAVEL_PRODUCTION_CACHE=false and the original environment; never change APP_KEY. A cache generation error intentionally prevents startup, rather than starting with partly generated caches. Inspect the private deployment log and roll back. Treat generated configuration files as secrets; do not copy them into backups, images, diagnostic uploads or public logs.

The container smoke workflow enables the flag against a disposable PostgreSQL database and checks config/route cache activation, private config-file permissions, platform routing and concurrent tenant isolation including distinct reader login providers. It must pass before production rollout. Verify publisher-specific CAPTCHA, OAuth callbacks, authenticated CMS routes, scheduling and migration status on staging. Benchmark after warmup with HOMEPAGE_PROFILE=false for the comparable load run; enable it only briefly for separate diagnostics. The existing profiler excludes early Laravel bootstrap, so compare end-to-end TTFB as well as its application timings.
