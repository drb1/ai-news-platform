#!/bin/bash
# Run locally on the publisher-owned host. Never download/execute a control-plane shell command.
set -Eeuo pipefail
umask 077
cd "$(dirname "$0")"
for name in app.env db.env release.env; do test -f "$name"; test ! -L "$name"; chmod 600 "$name"; done
: "${COMPOSE_PROJECT_NAME:?Choose a unique Compose project name}"
export COMPOSE_PROJECT_NAME
c(){ docker compose --env-file release.env -f remote-compose.yml "$@"; }
if [ -n "$(c ps -aq)" ]; then echo 'Existing containers found; use the update workflow.' >&2; exit 1; fi
# Registry login and secrets are configured locally by the operator.
c config --images | grep -Eq '^ghcr\.io/drb1/ai-news-platform@sha256:[a-f0-9]{64}$'
c pull
c up -d --wait db
if [[ -n "${TENANT_SNAPSHOT:-}" ]]; then
 : "${TENANT_MANIFEST_SHA:?Set verified source manifest SHA-256}"
 : "${TENANT_DOMAIN:?Set exact publisher domain}"
 [[ "$TENANT_MANIFEST_SHA" =~ ^[a-f0-9]{64}$ ]] || exit 1
 snapshot=$(realpath "$TENANT_SNAPSHOT")
 test -d "$snapshot"
 c run --rm --no-deps --entrypoint /bin/sh app -ec 'runuser -u www-data -- php artisan migrate --force --no-interaction'
 c run --rm --no-deps -v "$snapshot:/snapshot:ro" --entrypoint /bin/sh app -ec 'runuser -u www-data -- php artisan platform:tenant-restore --domain="$1" --directory=/snapshot --manifest-sha="$2" --localize-objects && runuser -u www-data -- php artisan platform:tenant-restore --domain="$1" --directory=/snapshot --manifest-sha="$2" --localize-objects --execute' sh "$TENANT_DOMAIN" "$TENANT_MANIFEST_SHA"
else
 c run --rm --no-deps --entrypoint /bin/sh app -ec 'runuser -u www-data -- php artisan migrate --force --no-interaction; runuser -u www-data -- php artisan platform:remote-sync --initialize'
fi
c up -d --wait app
echo 'Installation initialized. Configure the reverse proxy, DNS/TLS, local operator and owner before activating the publisher.'
