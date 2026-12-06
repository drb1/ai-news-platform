#!/usr/bin/env bash
# Preview by default. Only archives with a verified off-site digest in the central ledger are eligible.
set -Eeuo pipefail
umask 077
: "${APP_CONTAINER:?Set current central application container}"
: "${BACKUP_DIR:?Set dedicated private backup directory}"
days="${BACKUP_RETENTION_DAYS:-30}"
[[ "$days" =~ ^[0-9]+$ && "$days" -ge 14 && "$days" -le 3650 ]] || exit 2
[[ $# -eq 0 || ( $# -eq 1 && "$1" == --execute ) ]] || exit 2
test -d "$BACKUP_DIR"; test ! -L "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.backup.lock"; flock -n 9 || exit 1
# Always retain the newest two local archives, regardless of their dates.
mapfile -t archives < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'news-*.tar.age' -printf '%f\n' | LC_ALL=C sort -r)
for ((i=2;i<${#archives[@]};i++)); do
 name="${archives[i]}"; [[ "$name" =~ ^news-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\.tar\.age$ ]] || continue
 file="$BACKUP_DIR/$name"; test -f "$file"; test ! -L "$file"
 if ! find "$file" -mtime "+$days" -print -quit | grep -q .; then continue; fi
 sha=$(sha256sum "$file" | awk '{print $1}')
 # Read-only exact archive/digest check. Never remove the sole known recovery copy.
 docker exec -u www-data "$APP_CONTAINER" php artisan hosting:backup-retention-check --archive="$name" --sha256="$sha" || continue
 printf '%s %s\n' "${1:-preview}" "$file"
 if [[ $# -eq 1 ]]; then rm -- "$file"; fi
done
