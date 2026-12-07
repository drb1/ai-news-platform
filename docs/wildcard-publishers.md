# Shared public apex and managed publishers

For the central staging installation, use APP_URL=https://platform.drb.codes, PLATFORM_PUBLIC_HOST=platform.drb.codes, PLATFORM_ADMIN_HOST=admin.platform.drb.codes and PUBLISHER_BASE_DOMAIN=platform.drb.codes. A separate publisher base remains supported. Never use the admin hostname as the public host or publisher base. Managed names are a single non-reserved DNS label; unknown or inactive sites return 404, and centrally registered remote sites are not served by the central web router.

## DNS and TLS
- Point A records platform and *.platform in the drb.codes zone to the central IPv4. Set deploy separately. Review existing explicit A/AAAA/CNAME records; they take precedence over wildcard synthesis. Do not add AAAA until IPv6 reachability is confirmed.
- Initially configure exact Dokploy domains for platform, admin.platform, lnn.platform and (if central) nnh.platform, forwarding to application port 80 with HTTPS. Restrict staging and admin access before exposing them.
- Wildcard DNS does not configure Traefik or a certificate. For automatic managed sites, create a DNS-01 ACME resolver (or import a publicly trusted wildcard certificate and arrange renewal). Use the DNS provider's least-privilege zone-scoped credential in Traefik, not Laravel or Git. HTTP-01 cannot issue wildcard certificates. Inspect the installed Traefik static config, file-provider directory, entrypoints and generated application service before changing anything; back up the config and do not replace existing resolvers or routes.
- Add a separate dynamic file in the configured file-provider directory. Example fragment for Traefik v3 (replace the service reference, entrypoint and resolver with verified names; do not blindly apply):

```yaml
http:
  routers:
    managed-publishers:
      rule: 'HostRegexp(`^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.platform\.drb\.codes$`) && !Host(`admin.platform.drb.codes`)'
      priority: 1
      entryPoints:
        - websecure
      service: VERIFIED_APPLICATION_SERVICE@file
      tls:
        certResolver: VERIFIED_DNS_RESOLVER
        domains:
          - main: platform.drb.codes
            sans:
              - '*.platform.drb.codes'
```

Keep the staging access-control middleware on the wildcard router as well as exact routers; copy its verified reference from the existing staging route. Preserve exact admin/public routes and their middleware. Verify the explicit router priorities exceed the wildcard priority. Configure HTTP-to-HTTPS redirection using existing entrypoint settings. For an uploaded wildcard cert, omit the resolver and domains from this router's TLS config and verify the certificate is actually loaded. Never route the wildcard to Dokploy itself.

## Acceptance and dedicated VPS
- Test TLS without ignoring certificate errors: exact public and admin, two active managed tenants, unknown and inactive names (404), reserved names (404 unless intentionally configured as a platform service). Verify cross-tenant admin denial, host-only cookies and noindex staging. Check certificate renewal monitoring. Custom customer domains remain individually verified/routed with their own TLS.
- A dedicated publisher may retain its managed hostname: after verified migration and with customer approval, create an exact DNS override to the dedicated VPS, configure its own TLS, reconcile A/AAAA records and verify the dedicated lease. Do not share central wildcard private keys with tenants. Keep central routing disabled for remote-assigned websites. Roll back DNS only with compatible application/data state and an approved plan.
- This runbook is operator configuration, not an automated DNS/Traefik provisioning integration. Do not enable provider purchase or DNS automation until separately configured and accepted. See https://docs.dokploy.com/docs/core/domains and https://docs.dokploy.com/docs/core/certificates.
