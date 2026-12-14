# Central custom domains: automatic DNS, routing and HTTPS

This opt-in central deployment feature connects one external canonical hostname (plus optional www alias) to an existing active managed publisher of any CMS website type. It keeps the managed hostname active during provisioning. Superadmin confirms automatic cutover; owner self-service and custom-to-custom changes are not part of this first release. Start new publishers on their platform-managed hostname, activate them, then connect the external domain. Existing manually routed external domains and remote installations are unchanged.

## One-time deployment
Deploy the reviewed release/migration. Set the following application environment in Dokploy and deploy normally:

CUSTOM_DOMAINS_ENABLED=true
CUSTOM_DOMAINS_IPV4=<public IPv4 of this central ingress>

The feature requires production deployment role, active licence, configured managed base domain and a working managed route. Do not set the flag until the host helper is reviewed and installed. Do not mount /var/run/docker.sock, the Traefik directory or ACME files into the CMS.

On the VPS, inspect the actual static and dynamic Traefik configuration: confirm file provider watches /etc/dokploy/traefik/dynamic, the names of the HTTP and HTTPS entrypoints, the HTTP-01 ACME resolver (not the wildcard DNS resolver), and the existing application service name/provider. Check the generated target service in the existing application YAML. The host helper requires the exact service reference with @file, @swarm or @docker. Keep all existing Dokploy files unchanged. Ensure the original managed domain continues to route via its existing router or wildcard.

Copy the reviewed deploy/custom-domain-reconcile.py from the release to a root-owned directory (e.g. /opt/news-platform/domains/reconcile.py), verify ownership and inspect before running as root. Python 3, Docker CLI, curl and CA trust are required. Test manually:

python3 /opt/news-platform/domains/reconcile.py --app-filter NEWS_APP_CONTAINER_FILTER --service EXACT_SERVICE@file --resolver EXACT_HTTP_RESOLVER --http-entrypoint web --https-entrypoint websecure --dry-run

Replace all placeholders using the actual installation; do not guess service or resolver names. The dry run can reconcile DNS status but does not write routing files or promote. Once verified, run without --dry-run. Install a root cron entry every minute (or systemd timer) with the same reviewed arguments. Use absolute paths and a root-owned log with rotation. The helper locks concurrent runs, refuses ambiguous container selection, validates the manifest and writes only news-platform-custom-domains.yml atomically if its contents change. It never prints tokens. Failed command/manifest validation keeps the last routing file; failures should be monitored. Traefik hot reloads this file; its existing resolver handles certificate issuance and renewal. No Traefik restart is needed for each domain.

## Connect a publisher
In Platform Admin > Organisations > publisher > Websites > Automatic custom domain, enter the external canonical hostname (without www), select optional www and explicitly approve automatic cutover. Add the displayed unique TXT record, A record pointing to the central IPv4, and optional www CNAME. Use DNS-only records, not Cloudflare proxy, during provisioning. Remove conflicting AAAA/A records for these hosts only, leave mail DNS unchanged. Keep TXT in place and keep the old hosting available for rollback. No new Dokploy domain is needed. Do not manually create a duplicate route.

The host polls the DNS ownership and address; both canonical and requested www must resolve exclusively to the configured IPv4. It emits exact Host routers only after verification. It probes both HTTPS endpoints locally with correct SNI and certificate validation (no redirects, no certificate bypass) and checks a unique publisher marker. Only then does it call the internal promote command. The database atomically updates the site's canonical hostname and keeps its ID/content/licence/active state. Indexing is set false until final acceptance. The old managed host and www redirect safe GET/HEAD requests to the canonical domain; non-safe requests are rejected. Users may need to sign in again.

HTTP-01 cannot obtain the external certificate before the public DNS points here. There may be a short TLS/provisioning gap for visitors on the new hostname after the DNS switch; zero downtime is not guaranteed. Old WordPress remains available at its previous server while DNS propagates. For a zero-gap cutover use a separately prepared DNS-01 certificate and a reviewed migration plan. Test actual public routing, TLS, canonical URLs, sitemap, article URLs, images, OAuth redirect URIs, CAPTCHA allowed domains, email and external integrations before enabling indexing. This feature does not edit provider dashboards or mail DNS.

## Removal / limits
The Remove custom domain action cancels a pending request or returns to the original managed hostname and disables indexing; the next successful host reconciliation removes the custom routes. DNS rollback is still the operator's responsibility. Do not turn off the feature or change the configured ingress IPv4 while custom domains are active; remove them first. ACME certificates are retained/renewed by Traefik and are not manually deleted. Active status records successful TLS verification at activation, not ongoing public uptime; monitor certificate renewal and availability separately. DNS propagation, ACME rate limits, CA policies and existing manually configured proxy rules may delay provisioning. No wildcard certificates, proxied DNS, IPv6-only ingress, automatic provider-specific DNS edits, managed base-domain changes, remote VPS provisioning, or custom-to-custom transition in this initial release. Reconcile/remove connections before tenant relocation.

For Nepal News HD, use nepalnewshd.com with optional www, only after reviewing the actual current DNS and the host service/resolver names. Do not change DNS until the new feature and the host helper are deployed and tested.
