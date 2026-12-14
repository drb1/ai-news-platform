# Custom domain consolidation

The deployed domain system uses pending_publisher_domains, publisher_domain_aliases, the platform:pending-domain* commands and the existing news-external-domain-reconcile host service. Do not install the separate custom-domain-reconcile.py or enable CUSTOM_DOMAINS_ENABLED from PR #171. Its custom_domain_connections table would duplicate the domain control plane.

The superadmin can prepare, verify and cancel a request from Publisher > Websites > Connect an external domain. Set CUSTOM_DOMAIN_ORIGIN_IPV4 to the same verified public IPv4 as /etc/news-domain-reconcile.env to display DNS instructions. The web app never writes host routing files or runs root commands.

Readiness is advisory. An external route is still restricted to the probe path. Do not change DNS on a live commercial hostname without a migration plan. Full-route promotion, transactionally reserved canonical switching, rollback and optional www verification are separate gates before a live launch. The old PR should be retired only after its remaining useful capabilities are covered and tested in this architecture.

The derived publisher_hostname_claims table is a database-wide uniqueness index, not another domain registry. PostgreSQL and SQLite triggers keep it synchronized with canonical, pending and alias rows. The migration deliberately rejects pre-existing duplicate claims; review any collision before deployment. SQLite-to-PostgreSQL transfers reconstruct the index using destination triggers. Do not copy or manually edit derived claim rows.

## Full-host routing rehearsal

Install deploy/news-domain-route-rehearsal.py as /usr/local/sbin/news-domain-route-rehearsal (root-owned, mode 0750). Run with WEBSITE_ID --preview first, then explicitly --rehearse only for an approved test hostname with fresh DNS and TLS readiness. The helper uses the shared routing lock, a separate rehearsal YAML filename, normal TLS certificate validation and pinned local/public-origin addresses. It validates both the managed canonical host and pending host, checks that the pending homepage is still unavailable, and removes only the rehearsal file it created. No canonical domain is modified. If interrupted by a forced shutdown, inspect any residual news-cutover-rehearsal-*.yml manually before retrying. Exact-host file/label checks are not a complete inventory of wildcard or other proxy routes; operator review remains required. The live DNS/ACME and full cutover/rollback flow must be tested separately.
