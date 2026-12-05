# Hosting roadmap: implementation and release boundaries

## Billing and monitoring
Central Hosting management records shared publisher contracts. Hosting packages & billing lets operators assign a template or custom price, monthly/annual periods and a next billing date. Existing records are not automatically scheduled. The scheduler issues one due period per eligible active integrated contract per daily run; repeat runs do not duplicate periods. Annual price is 12 times the monthly equivalent. No card charges, tax invoices, automatic suspension, or dedicated VPS recurring invoices are implemented. Payment references are manually reconciled. Owner Billing > Hosting & usage shows that site's statement history and cached media inventory; no unrelated site data or API credentials. Storage thresholds are advisory. Database size, bandwidth and per-publisher CPU/RAM are not measured; hard quotas require an audit of all direct storage writes, imports and object writes.

## Provider integration
Hetzner is an optional documented API adapter (https://docs.hetzner.cloud/reference/cloud), not a replacement for LiquidServers. Its cloud orders are individually billed, not a prepaid pool. Use a dedicated provider project with least privilege, configure HOSTING_HETZNER_TOKEN in secret environment configuration, and leave HOSTING_ALLOW_PROVISION=false until ready. Create a manual capacity budget pool named with provider hetzner and reserve a resale allocation matching an actual provider server type. Review preview prices and taxes:
  php artisan hosting:provision ID --type=TYPE --location=LOCATION --ssh-key=KEY_ID
Only after an operator approves the real cost, enables the provisioning flag and confirms the allocation:
  php artisan hosting:provision ID --type=TYPE --location=LOCATION --ssh-key=KEY_ID --execute --confirm-allocation=ID
A submitted request is durably recorded before POST; never retry a paid request automatically. The same parameters with --reconcile instead of --execute only query the provider and match the exact name, request label and server type. No missing-server lookup authorizes a second create. Reconcile unknown outcomes in the provider portal. Existing provider-linked requests currently block ledger edits/releases; lifecycle actions and explicit operator recovery still need implementation. No production orders or credentials were used in development.

LiquidServers API details are in its authenticated reseller portal. Do not fabricate endpoints or use shared owner passwords. Live pool synchronisation, provisioning, resize and cancellation require a reviewed API contract and disposable VPS acceptance test.

## Deployment and migration
Existing deploy/remote-install.sh, signed leases and digest-pinned update runner are retained. The new provider command creates an OS server only; it does not install the CMS or transmit installation credentials. Use the existing operator-controlled remote deployment process. Full remote-to-central restoration is not implemented: existing restore requires an empty dedicated database. Do not restore into LNN's live shared database. Must remap tenant IDs, structured content references, media, user accounts and preserve the central licence with a quiesced source and isolated rehearsal.

## Release gates
Require SQLite/PostgreSQL quality gate, container smoke, dependency audits, remote acceptance with actual separate servers, load testing with realistic archive/media, backup restore rehearsal, tenant isolation and authentication review, provider cost approval, DNS/TLS checks, rollback plan and monitoring. CI alone is not an independent security audit or production readiness sign-off. No production launch is authorized by this code.

Read-only return preflight on the central server: `php artisan platform:tenant-return-preflight --domain=DOMAIN --directory=/private/snapshot --manifest-sha=SHA256`. Requires the inactive remote-linked central placeholder. Checks schema, manifest and file digests, row ownership, reports source primary-key collisions and existing tenant row counts. Does not authorize an import or remap IDs. Run on a staging clone for large archives; collision queries are per row.

## Follow-up implementation

See `docs/hosting-hardening.md` for the guarded return importer, original-media quota, dedicated VPS statements, hosting payment checkout, health alerts and managed SSH installer. Earlier gaps described above are superseded only where explicitly covered by the new runbook.
