#!/bin/bash
# Restore into a NEW disposable PostgreSQL container with no published ports.
set -Eeuo pipefail
umask 077
: "${BACKUP_FILE:?Set BACKUP_FILE}"
: "${AGE_IDENTITY:?Set path to private age identity}"
work=$(mktemp -d)
restore="news-restore-check-$(date +%s)-$$"
cleanup(){ status=$?; docker rm -f "$restore" >/dev/null 2>&1 || true; rm -rf -- "$work"; exit "$status"; }
trap cleanup EXIT
trap 'exit 130' INT TERM
age -d -i "$AGE_IDENTITY" "$BACKUP_FILE" | tar -x -C "$work" --no-same-owner --no-same-permissions -- database.dump media.tar app-key database.list postgres-image created-at SHA256SUMS
(cd "$work"; sha256sum -c SHA256SUMS)
image=$(cat "$work/postgres-image")
# Use only a preinstalled trusted image; no arbitrary pull or host mount.
docker image inspect "$image" >/dev/null
docker run --pull=never -d --name "$restore" --network none -e POSTGRES_PASSWORD="$(openssl rand -hex 24)" -e POSTGRES_DB=restore_check "$image" >/dev/null
for i in $(seq 1 60); do if docker exec "$restore" pg_isready -U postgres -d restore_check >/dev/null; then break; fi; sleep 2; done
docker exec -i "$restore" pg_restore -U postgres -d restore_check --no-owner --no-acl --exit-on-error <"$work/database.dump"
docker exec "$restore" psql -U postgres -d restore_check -v ON_ERROR_STOP=1 -c 'SELECT count(*) AS websites FROM websites; SELECT count(*) AS articles FROM articles; SELECT count(*) AS users FROM users; SELECT count(*) AS migrations FROM migrations;'
mkdir "$work/restored-media"
tar -xf "$work/media.tar" -C "$work/restored-media" --no-same-owner --no-same-permissions
test -d "$work/restored-media/private"
test -d "$work/restored-media/public"
# Verify referenced private files exist, not only that tar can be opened.
docker exec "$restore" psql -U postgres -d restore_check -At -c "SELECT image_path FROM articles WHERE image_path IS NOT NULL UNION SELECT path FROM media_assets UNION SELECT payload->>'path' FROM ai_outputs WHERE kind IN ('audio','audio_en','thumbnail') AND payload->>'path' IS NOT NULL" >"$work/references"
while IFS= read -r path; do
 [ -n "$path" ] || continue
 case "$path" in /*|../*|*/../*|*/..) echo 'Unsafe stored path' >&2; exit 1;; esac
 test -f "$work/restored-media/private/$path" || { echo "Missing referenced media: $path" >&2; exit 1; }
done <"$work/references"
echo 'PASS: encrypted archive, database restore and referenced private media verified in an isolated environment.'
