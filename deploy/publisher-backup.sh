#!/bin/bash
# Host operator only. Requires an inactive publisher and an externally enforced write freeze.
set -Eeuo pipefail
umask 077
: "${APP_CONTAINER:?Set the existing news application container}"
: "${PUBLISHER_DOMAIN:?Set exact publisher domain}"
: "${BACKUP_DIR:?Set private host backup directory}"
: "${AGE_RECIPIENT:?Set publisher backup public age recipient}"
: "${CONFIRM_PUBLISHER_FROZEN:?Set true after freezing publisher writers}"
[[ "$CONFIRM_PUBLISHER_FROZEN" == true ]] || exit 1
[[ "$PUBLISHER_DOMAIN" =~ ^[a-z0-9.-]+$ ]] || exit 1
for cmd in docker age tar jq sha256sum openssl flock; do command -v "$cmd" >/dev/null; done
mkdir -p "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.publisher-$PUBLISHER_DOMAIN.lock"
flock -n 9 || exit 1
work=$(docker exec -u www-data "$APP_CONTAINER" mktemp -d /tmp/publisher-snapshot.XXXXXXXX)
name="tenant-$(date -u +%Y%m%dT%H%M%SZ)-$(openssl rand -hex 8).tar.age"
file="$BACKUP_DIR/$name"
cleanup(){ status=$?; docker exec -u www-data "$APP_CONTAINER" rm -rf -- "$work" >/dev/null 2>&1 || status=1; rm -f -- "$file.partial"; exit "$status"; }
trap cleanup EXIT
trap 'exit 130' INT TERM
result=$(docker exec -u www-data "$APP_CONTAINER" php artisan platform:tenant-export --domain="$PUBLISHER_DOMAIN" --directory="$work" --confirm-inactive --no-ansi)
manifest=$(jq -er '.manifest_sha256' <<<"$result")
docker exec "$APP_CONTAINER" tar -C "$work" -cf - . | age -r "$AGE_RECIPIENT" -o "$file.partial"
test -s "$file.partial"
mv "$file.partial" "$file"
sha=$(sha256sum "$file" | awk '{print $1}')
bytes=$(stat -c '%s' "$file")
printf '%s  %s\n' "$sha" "$name" >"$file.sha256"
printf '%s\n' "$manifest" >"$file.manifest"
if [[ "${PUBLISHER_BACKUP_UPLOAD:-true}" == true ]]; then
 docker exec -i -u www-data "$APP_CONTAINER" php artisan platform:publisher-backup-upload --domain="$PUBLISHER_DOMAIN" --name="$name" --bytes="$bytes" --sha256="$sha" --manifest-sha="$manifest" --confirm-encrypted <"$file"
fi
echo "Encrypted tenant recovery snapshot retained: $file"
echo "Manifest: $manifest. Perform a disposable restore before calling this a verified recovery."
