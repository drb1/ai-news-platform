#!/bin/bash
# Local opt-in runner, e.g. an operator-approved maintenance-window cron.
# Never mount Docker socket in the PHP application.
set -Eeuo pipefail
umask 077
cd "$(dirname "$0")"
: "${COMPOSE_PROJECT_NAME:?Set the dedicated Compose project name}"
: "${REMOTE_UPDATE_ENABLED:?Set true only on an approved dedicated deployment}"
: "${BACKUP_DIR:?Set the private backup directory}"
: "${AGE_RECIPIENT:?Set age backup recipient}"
: "${AGE_IDENTITY:?Set locally protected age identity for verification}"
[[ "$REMOTE_UPDATE_ENABLED" == true ]] || exit 1
# Operator must arrange a write freeze at the external proxy while this runs.
[[ "${REMOTE_MAINTENANCE_CONFIRMED:-false}" == true ]] || { echo 'External maintenance/write freeze required.' >&2; exit 1; }
for name in app.env db.env release.env; do test -f "$name"; test ! -L "$name"; done
exec 9>.remote-update.lock
flock -n 9 || exit 0
c(){ docker compose --env-file release.env -f remote-compose.yml "$@"; }
app(){ c exec -T -u www-data app php artisan "$@"; }
app platform:remote-sync
plan=$(app platform:remote-release --no-ansi)
image=$(jq -er '.image' <<<"$plan");version=$(jq -er '.version' <<<"$plan");rollback=$(jq -er '.rollback_safe|tostring' <<<"$plan")
[[ "$image" =~ ^ghcr\.io/drb1/ai-news-platform@sha256:[a-f0-9]{64}$ && "$version" =~ ^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,99}$ ]] || exit 1
old=$(c config --images | grep -E '^ghcr\.io/drb1/ai-news-platform@sha256:[a-f0-9]{64}$')
[[ "$old" != "$image" ]] || exit 0
# Reject a non-dedicated installation or running transfer; preserve database and original image.
app platform:remote-update-preflight
export APP_CONTAINER="$(c ps -q app)" DB_CONTAINER="$(c ps -q db)" BACKUP_KEEP_LOCAL=true
test -n "$APP_CONTAINER";test -n "$DB_CONTAINER"
docker pull "$image"
# Existing backup process creates a full encrypted database + media archive.
log=$(mktemp)
trap 'rm -f "$log"' EXIT
bash backup.sh | tee "$log"
export BACKUP_FILE="$(sed -n 's/^Encrypted backup created: //p' "$log" | tail -n1)"
test -f "$BACKUP_FILE"
bash verify-backup.sh
sha=$(sha256sum "$BACKUP_FILE" | awk '{print $1}')
app platform:remote-report --backup-sha="$sha"
cp release.env release.previous.env
port=$(grep -E '^NEWS_HTTP_PORT=[0-9]+$' release.env || true)
printf 'NEWS_IMAGE=%s\nNEWS_RELEASE_VERSION=%s\n%s\n' "$image" "$version" "$port" >release.next.env
c stop app
mv release.next.env release.env
# Migrations are explicit and run with all app writers stopped.
if c run --rm --no-deps --entrypoint /bin/sh app -ec 'runuser -u www-data -- php artisan migrate --force --no-interaction' && c up -d --wait --wait-timeout 120 app && app platform:remote-sync; then
 app platform:remote-report --image="$image" --status=applied
 app platform:remote-sync
 echo 'Update healthy; retain verified backup and previous release file.'
else
 c stop app || true
 if [[ "$rollback" == true ]]; then
  cp release.previous.env release.env
  c up -d --wait --wait-timeout 120 app
  app platform:remote-report --image="$old" --status=rolled_back
  app platform:remote-sync || true
 else
  echo "Update failed; app stopped. Restore verified backup under operator control before schema-incompatible rollback: $BACKUP_FILE" >&2
 fi
 exit 1
fi
