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
c run --rm --no-deps --entrypoint /bin/sh app -ec 'runuser -u www-data -- php artisan migrate --force --no-interaction; runuser -u www-data -- php artisan platform:remote-sync --initialize'
c up -d --wait app
echo 'Installation initialized. Configure the reverse proxy, DNS/TLS, local operator and owner before activating the publisher.'
