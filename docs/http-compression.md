# HTTP compression — controlled staging trial

Apache uses the PHP Apache Debian base image. Its packaged deflate.conf may already enable broad MIME-based compression, even if our Dockerfile does not configure it. Traefik or a CDN may also independently compress. Inspect both origin and public response headers rather than assuming compression is disabled. ApacheBench does not request gzip by default; the previous 108.5 KiB HTML body is not a measurement of browser wire size.

HTTP_COMPRESSION_MODE=legacy (default) retains the image's compression defaults. HTTP_COMPRESSION_MODE=safe enables mod_deflate with level 3, removes the packaged broad filter configuration, and installs a narrowly scoped filter. HTTP_COMPRESSION_MODE=off disables both our scoped filter and the packaged broad filter. Set the mode in Dokploy and deploy a fresh container; no database migration or cache flush. Startup validates Apache configuration. Do not change the worker count, Redis flags or database settings during an isolated comparison.

Safe mode negotiates gzip only for CSS/JavaScript under /css, /js and /build, with matching MIME types, or cookie-free, authorization-free GET / and /en with no query string. Range requests, already encoded responses and Cache-Control: no-transform are excluded. Other dynamic HTML (including login, admin, article, authenticated and existing-session homepages) is intentionally not compressed by this Apache filter to limit compression side-channel exposure; the homepage still contains a fresh session CSRF token. Media already compressed by their formats, archives, fonts and audio are not targeted. No blanket compression of personalised pages. This is a conservative trial, not proof against all compression side channels. The upstream proxy/CDN must not independently compress sensitive pages; the Apache option cannot enforce that. No cache lifetime or public/private cache policy is changed. The filter uses the original request line so Laravel FallbackResource internal redirects do not broaden the scope. Vary headers distinguish negotiated representations.

## Before change: inspect the existing image
    docker exec "$APP" apache2ctl -M | grep -E 'deflate|brotli|filter'
    docker exec "$APP" sh -c 'ls -l /etc/apache2/mods-enabled/deflate.conf /etc/apache2/conf-enabled/news-http-compression.conf 2>/dev/null || true'
    curl -sS -H 'Accept-Encoding: gzip' -o /dev/null -w 'HTTP %{http_code} wire %{size_download} bytes\n' -D - "$URL" | grep -Ei '^HTTP|^Content-Encoding:|^Vary:|^Cache-Control:|^HTTP.*wire'

## Staging verification after enabling safe mode
    docker exec "$APP" sh deploy/compression-check.sh http://127.0.0.1 YOUR-PUBLISHER-HOST
    docker exec "$APP" sh deploy/compression-check.sh https://YOUR-PUBLISHER-HOST

The probe makes a small number of independent GETs (no session cookies retained), checks gzip validity, cookie/auth/query/login bypass and static CSS byte-for-byte decompression, and prints only status, wire body bytes and TTFB. It uses a temporary private directory and removes headers/bodies on exit. A public probe failure when origin passes can indicate a proxy or CDN override, not necessarily an Apache failure. Inspect the actual response headers privately; never post session cookies. Use staging, not a live production publisher.

Compare origin and external results, gzip vs identity body sizes, and matched concurrent workloads with and without Accept-Encoding: gzip. Keep load generation on a separate machine, no profiling, and fixed caching/worker settings. Lower compression CPU level is intentional given prior CPU saturation; compression saves bandwidth but may reduce throughput. Measure both before claiming speedup. Browser visits carrying cookies will not receive compressed dynamic HTML in safe mode. No layout/minification changes are made. If regression occurs, redeploy the previous known-good image or set HTTP_COMPRESSION_MODE=legacy in a fresh container; use off when testing an uncompressed origin. Verify upstream compression separately.

The scoped config was tested against a local Apache 2.4/PHP fixture with FallbackResource, not the project Docker image or actual publisher. CI and staging acceptance are still required.
