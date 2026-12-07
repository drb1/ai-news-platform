# Central deployment and launch gates

Use a newly purchased, authorised server only. Never redeploy onto the previous client-owned VPS. The following is a runbook, not evidence of a live installation.

## Stage 1 — isolated staging
- Confirm provider allows commercial SaaS, root/Docker, allocation resizing, and reseller use; obtain API documentation before automating orders.
- Install supported OS, firewall (SSH restricted to operator IP where practical, HTTP/HTTPS only public), Docker/Dokploy, patching and independent monitoring. Do not expose PostgreSQL or Redis.
- Suggested hostnames (not created or verified): deploy.drb.codes, platform.drb.codes, admin.platform.drb.codes, and publisher subdomains under platform.drb.codes (public apex may also be the publisher base). See docs/wildcard-publishers.md. Confirm DNS and certificates before access; restrict staging to authorised testers.
- Follow docs/dokploy-deployment.md for an independent PostgreSQL service, persistent media volume, separate credentials and staging branch. Disable automatic deployment. Set DEPLOYMENT_ROLE=staging, APP_ENV=production, APP_DEBUG=false, FORCE_HTTPS=true, SESSION_ENCRYPT=true, SESSION_SECURE_COOKIE=true. Leave SESSION_DOMAIN unset. Verify actual proxy IP/CIDR.
- Generate fresh APP_KEY and central Ed25519 key only for a new installation; secure backups of both outside the server. Never print keys in a ticket or commit. Keep remote enrolment fields empty. Configure real mail/CAPTCHA before opening access.
- Start with provider purchasing, live Stripe, autopay, registration and AI spending disabled. Use the environment example and existing deployment documentation.
- Apply initial migrations only to the new database, run platform:initialize and platform:create-admin interactively, then disable automatic migrations.
- Run php artisan platform:deployment-check; resolve errors and review warnings. Run migrate:status, schedule:list and supervisorctl status. Check HTTPS, noindex, database privacy and media persistence after container restart.
- Create synthetic integrated publisher and dedicated remote publisher; follow system-acceptance-matrix.md. Verify real provider sandbox responses, alert delivery, backup upload and isolated off-site restore. Do not use live customer data without consent.

## Stage 2 — public launch
- Record the exact staging commit and both successful CI workflows. Review unresolved security and operational risks; approve release and rollback plan.
- Use distinct production database, storage, secrets and hostnames from staging. Pin approved image/commit. Require platform MFA, transactional mail and CAPTCHA. The MFA requirement is a launch policy; no application login setting is modified by the checker.
- Run php artisan platform:deployment-check --launch (DEPLOYMENT_ROLE=production). This checks configuration only, not external connectivity or legal compliance.
- Record actual DNS/TLS, firewall, external health checks, off-site restore and recovery timing. Validate archive import, storage usage and realistic traffic on purchased capacity.
- Verify legal supplier details, customer agreements and billing notices before opening registration. Leave live payments, provider purchases and automatic collections disabled until separately authorised following sandbox acceptance.
- Obtain explicit approval before directing real domains or customer data to production. Retain source and known-good snapshots until reconciliation is complete.
- Roll back compatible code and database/media state together; never erase customer data to roll back.

## Evidence required
Record date, operator, environment, commit/image, test result, evidence link, open risks and approval for each gate. Do not record secret values. A passing preflight does not prove production readiness. Provider availability, actual VPS, independent object storage, real AI and Stripe sandbox and domain cutover remain external dependencies.
