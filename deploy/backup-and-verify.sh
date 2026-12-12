#!/usr/bin/env bash
# Opt-in online capture and disposable recovery rehearsal on a suitably provisioned host.
set -Eeuo pipefail
umask 077
: "${APP_CONTAINER:?Set current central container}"
: "${DB_CONTAINER:?Set current database container}"
: "${BACKUP_DIR:?Set dedicated private directory}"
: "${AGE_RECIPIENT:?Set public age recipient}"
: "${AGE_IDENTITY:?Set private identity file on the isolated backup host}"
: "${CONFIRM_ISOLATED_RESTORE:?Set true only after approving an isolated recovery rehearsal}"
[[ "$CONFIRM_ISOLATED_RESTORE" == true ]] || exit 1
[[ -f "$AGE_IDENTITY" && ! -L "$AGE_IDENTITY" ]] || exit 1
here="$(cd -- "$(dirname -- "$0")" && pwd)"
mkdir -p "$BACKUP_DIR"
exec 8>"$BACKUP_DIR/.backup-and-verify.lock"; flock -n 8 || exit 1
# Keep this run's local copy; deletion remains a separate evidence-gated retention operation.
export RECORD_HOST_BACKUPS=true BACKUP_KEEP_LOCAL=true BACKUP_LATEST_ONLY=false
marker=$(mktemp "$BACKUP_DIR/.capture-marker.XXXXXX")
trap 'rm -f -- "$marker"' EXIT
bash "$here/backup.sh"
mapfile -t created < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'news-*.tar.age' -newer "$marker" -print)
[[ ${#created[@]} -eq 1 ]] || { echo 'Could not identify the unique new archive; verify manually.' >&2; exit 1; }
archive="${created[0]}"
# verify-backup creates a disposable isolated database. Do not run on a resource-constrained live host.
BACKUP_FILE="$archive" bash "$here/verify-backup.sh"
sha=$(sha256sum "$archive" | awk '{print $1}')
docker exec -u www-data "$APP_CONTAINER" php artisan hosting:record-restore-check --archive="$(basename "$archive")" --sha256="$sha" --confirm-isolated-restore
echo 'Backup and isolated restore check recorded; retention remains explicit.'
