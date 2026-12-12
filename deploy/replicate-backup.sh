#!/bin/bash
# Retry an existing encrypted archive, or rotate around an already verified off-site archive.
set -Eeuo pipefail
umask 077
: "${APP_CONTAINER:?Set current application container}"
: "${BACKUP_DIR:?Set dedicated private backup directory}"
here="$(cd -- "$(dirname -- "$0")" && pwd)"
source "$here/backup-replication.sh"
validate_backup_policy
[[ -d "$BACKUP_DIR" && ! -L "$BACKUP_DIR" ]]
exec 9>"$BACKUP_DIR/.backup.lock"
flock -n 9 || { echo 'Backup already running' >&2; exit 1; }
if [[ $# -eq 1 ]]; then
 valid_backup_name "$1"
 replicate_backup "$BACKUP_DIR/$1"
elif [[ $# -eq 2 && "$1" == --rotate-only ]]; then
 valid_backup_name "$2"
 [[ "${RECORD_HOST_BACKUPS:-false}" == true ]]
 opts=()
 if [[ "${BACKUP_GENERATIONAL:-false}" == true ]]; then
  opts+=(--generational)
 else
  [[ "${BACKUP_LATEST_ONLY:-false}" == true ]]
 fi
 result=$(docker exec -u www-data "$APP_CONTAINER" php artisan news:backup-rotate --no-ansi --name="$2" --execute "${opts[@]}")
 printf '%s\n' "$result"
 grep -Fxq BACKUP_ROTATION_COMPLETE <<<"$result"
 cleanup_superseded_local "$2"
else
 echo 'Usage: replicate-backup.sh ARCHIVE_NAME | --rotate-only VERIFIED_ARCHIVE_NAME' >&2
 exit 2
fi
