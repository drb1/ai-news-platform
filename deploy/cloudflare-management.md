# Central Cloudflare management

## Rollout
1. Back up PostgreSQL, deploy the staging image with the new code, run `php artisan migrate --force` (or set RUN_MIGRATIONS=true for this deployment), and verify migrate:status. Keep CENTRAL_MEDIA_HOST=cdn.drb.codes and NEWS_IMAGE_CDN_TTL=60.
2. Open Platform Admin → Infrastructure → CDN management (/platform-admin/cdn). Enter your Cloudflare zone ID, zone name and a scoped API token with Zone Read and Cache Purge, optional DNS Write and Analytics Read. Restrict it to the specific zone. Do not put the token into chat, source code, logs or the environment of a remote publisher. The token is encrypted with APP_KEY and excluded from model serialization and validation flashing. Save verifies zone identity and status, not every permission.
3. Set the central origin public IPv4 only if provisioning DNS. Automatic DNS is opt-in, processes new/renamed managed local publishers, creates a DNS-only A record, and never updates/deletes conflicting records. Existing wildcard DNS can remain. It does not activate a publisher or provision Traefik routes/certificates.
4. Test manual queue purge and verify an actual previously cached URL returns MISS then HIT. Scheduler processes up to 10 prefix jobs per minute; errors back off, and concurrent invalidations preserve new generations. Changes captured by Eloquent events include article edits/unpublish/delete, translations, published design, media path and campaign changes, and publisher settings. Bulk SQL writes, external file replacement, importers bypassing events and cache purges racing in-flight requests are not guaranteed to invalidate immediately. Keep 60s maximum TTL. Direct-origin policy still protects private requests; urgent takedown requires verified purge and origin denial.
5. Enable revisioned news image URLs for one publisher, inspect home, both editions, inline images, srcset, actual CDN hits, then edit an image and verify a new revision parameter. Existing URLs remain valid subject to visibility checks. Revision URLs are not immutable byte-addressed artifacts; no longer TTL yet. Manual purge remains available for same-path media replacements.
6. Enable commercial images separately for each publisher and test all placements, optimized variants, expired campaigns, and original responses. Original creatives stay no-store. This does not evade ad blockers.
7. Health checks run every five minutes and record HTTPS robots reachability, not a guarantee that images or direct-origin TLS work. Analytics query the last 24 hours, grouped by cache status, on the central hostname and optional publisher path; availability depends on token and Cloudflare plan. Sampled counts and HIT bytes are informational, not a billing ledger.

## Scheduler commands
- platform:cdn-purge-queue
- platform:cdn-dns-queue
- platform:cdn-health
Check schedule:list, pending/retry counts and the application log. If an API call fails, the existing 60s cache policy remains intact. Do not increase TTL or force Cloudflare caching when the API is unavailable.

## Wildcard routing and automatic renewal (operator-side)
Configure a separate Cloudflare token scoped to DNS Write and Zone Read in Dokploy's Traefik environment using the Cloudflare lego DNS provider's CF_DNS_API_TOKEN. Do not share the application API token or mount the Docker socket into Laravel. Back up Traefik static/dynamic config and acme storage. Add a new ACME resolver to the existing configuration (merge, do not overwrite):
```yaml
certificatesResolvers:
  cloudflare:
    acme:
      email: YOUR_ACME_EMAIL
      storage: /etc/dokploy/traefik/acme-cloudflare.json
      dnsChallenge:
        provider: cloudflare
```
The storage path is illustrative: confirm the actual persistent mount and create the file mode 0600. Test the resolver with a staging ACME CA and separate storage first. Configure a TLS wildcard router for exactly one publisher label on the managed suffix (Traefik v3 HostRegexp syntax), using the existing app service and HTTPS entrypoint, low priority relative to exact host routers. Configure tls.certResolver=cloudflare and tls.domains.main=drb.codes, sans=[*.drb.codes]. Do not route apex, www, deploy, admin, cdn or mail hosts through the publisher wildcard. Laravel still checks each publisher hostname against its active database row. Ensure the Dokploy configuration survives redeployments. Validate with direct --resolve HTTPS requests and openssl s_client before deleting legacy DNS. No automated modifications to Traefik are performed by this application. Keep Vercel apex/www, mail records and the current public platform hostname intact; move the latter to a new separate subdomain if it still uses platform.drb.codes before retiring old records.

References: https://docs.dokploy.com/docs/core/web-server ; https://doc.traefik.io/traefik/reference/install-configuration/tls/certificate-resolvers/acme/ ; https://developers.cloudflare.com/api/cache/methods/purge/ ; https://developers.cloudflare.com/api/dns/records/methods/create/

## Explicitly not enabled
Custom CDN hostnames and dedicated remote origin integration require separate host ownership verification, TLS and remote trust configuration. Usage billing requires a durable, audited, non-sampled usage ledger and a contractual pricing model. Analytics estimates must not be used to issue invoices. These are not delivered by this module. No live Cloudflare DNS, certificates, account credentials or billing settings are modified by merging this code.
