#!/bin/bash
# Sourced by backup.sh and replicate-backup.sh while the same host flock is held.
# No credentials or unencrypted contents are passed to this helper.

validate_backup_policy(){
 case "${BACKUP_KEEP_LOCAL:-true}" in true|false) ;; *) echo 'Invalid BACKUP_KEEP_LOCAL' >&2; return 1;; esac
 case "${RECORD_HOST_BACKUPS:-false}" in true|false) ;; *) echo 'Invalid RECORD_HOST_BACKUPS' >&2; return 1;; esac
 case "${BACKUP_LATEST_ONLY:-false}" in true|false) ;; *) echo 'Invalid BACKUP_LATEST_ONLY' >&2; return 1;; esac
 case "${BACKUP_GENERATIONAL:-false}" in true|false) ;; *) echo 'Invalid BACKUP_GENERATIONAL' >&2; return 1;; esac
 if [[ "${BACKUP_GENERATIONAL:-false}" == true ]]; then
  [[ "${BACKUP_LATEST_ONLY:-false}" == false && "${RECORD_HOST_BACKUPS:-false}" == true ]] || { echo 'Generational retention requires ledger recording and disables latest-only retention.' >&2; return 1; }
 fi
 if [[ "${BACKUP_LATEST_ONLY:-false}" == true && "${RECORD_HOST_BACKUPS:-false}" != true ]]; then
  echo 'Latest-only retention requires RECORD_HOST_BACKUPS=true.' >&2; return 1
 fi
}
valid_backup_name(){
 [[ "$1" =~ ^news-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\.tar\.age$ ]]
}
cleanup_superseded_local(){
 local replacement="$1" file name sha
 valid_backup_name "$replacement" || return 1
 [[ "${BACKUP_KEEP_LOCAL:-true}" == false && "${BACKUP_LATEST_ONLY:-false}" == true ]] || return 0
 while IFS= read -r -d '' file; do
  name=$(basename -- "$file")
  valid_backup_name "$name" || continue
  [[ "${name:5:16}" < "${replacement:5:16}" ]] || continue
  [[ -f "$file" && ! -L "$file" ]] || continue
  sha=$(sha256sum -- "$file" | awk '{print $1}')
  if docker exec -u www-data "$APP_CONTAINER" php artisan hosting:backup-superseded-check --no-ansi --replacement="$replacement" --archive="$name" --sha256="$sha"; then
   rm -- "$file"
   echo "Removed superseded local archive: $name"
  else
   echo "Retained unconfirmed local archive: $name" >&2
  fi
 done < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'news-*.tar.age' -print0)
}
replicate_backup(){
 local archive="$1" name bytes sha result
 local -a opts=()
 validate_backup_policy || return 1
 name=$(basename -- "$archive")
 valid_backup_name "$name" || return 1
 [[ "$archive" == "$BACKUP_DIR/$name" && -f "$archive" && ! -L "$archive" && -s "$archive" ]] || return 1
 bytes=$(stat -c '%s' -- "$archive")
 sha=$(sha256sum -- "$archive" | awk '{print $1}')
 if [[ "${RECORD_HOST_BACKUPS:-false}" == true ]]; then opts+=(--record); fi
 if [[ "${BACKUP_LATEST_ONLY:-false}" == true ]]; then opts+=(--latest-only); fi
 if [[ "${BACKUP_GENERATIONAL:-false}" == true ]]; then opts+=(--generational); fi
 if ! result=$(docker exec -i -u www-data "$APP_CONTAINER" php artisan news:backup-upload --no-ansi --name="$name" --bytes="$bytes" --sha256="$sha" "${opts[@]}" <"$archive"); then
  printf '%s\n' "$result" >&2
  echo 'Upload or retention not confirmed; local archive retained.' >&2
  return 1
 fi
 printf '%s\n' "$result"
 # Require an explicit success marker as well as a successful exit code.
 grep -Fxq "Verified encrypted object: backups/$name" <<<"$result" || return 1
 if [[ "${BACKUP_KEEP_LOCAL:-true}" == false ]]; then
  rm -- "$archive"
  echo "Removed verified local archive: $name"
 fi
 if grep -Fxq 'BACKUP_ROTATION_COMPLETE' <<<"$result"; then cleanup_superseded_local "$name"; fi
}
