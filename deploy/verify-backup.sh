#!/bin/bash
# Restore into a NEW disposable PostgreSQL container with no published ports.
# Run on a trusted recovery machine, not the production host.
set -Eeuo pipefail
umask 077
: "${BACKUP_FILE:?Set BACKUP_FILE}"
: "${AGE_IDENTITY:?Set path to private age identity}"
for cmd in docker age tar openssl; do command -v "$cmd" >/dev/null; done
if command -v sha256sum >/dev/null; then
 checksum(){ sha256sum "$@"; }
elif command -v shasum >/dev/null; then
 checksum(){ shasum -a 256 "$@"; }
else
 echo 'A SHA-256 checksum utility is required.' >&2; exit 1
fi
[[ -f "$BACKUP_FILE" && -s "$BACKUP_FILE" && -f "$AGE_IDENTITY" && -s "$AGE_IDENTITY" ]] || { echo 'Backup archive and recovery identity are required.' >&2; exit 1; }
if [[ -n "${EXPECTED_BACKUP_SHA256:-}" ]]; then
 [[ "$EXPECTED_BACKUP_SHA256" =~ ^[a-f0-9]{64}$ ]] || { echo 'Invalid expected SHA-256.' >&2; exit 1; }
 actual=$(checksum "$BACKUP_FILE" | awk '{print $1}')
 [[ "$actual" == "$EXPECTED_BACKUP_SHA256" ]] || { echo 'Encrypted archive SHA-256 mismatch.' >&2; exit 1; }
 echo 'PASS: encrypted archive matches the recorded off-site SHA-256.'
fi
if [[ -n "${EXPECTED_ARTICLE_COUNT:-}" ]]; then
 [[ "$EXPECTED_ARTICLE_COUNT" =~ ^[0-9]+$ ]] || { echo 'Invalid expected article count.' >&2; exit 1; }
fi
root="${RECOVERY_WORK_ROOT:-${TMPDIR:-/tmp}}"
[[ -d "$root" && -w "$root" ]] || { echo 'Recovery workspace is not writable.' >&2; exit 1; }
work=$(mktemp -d "${root%/}/news-recovery.XXXXXXXX")
restore="news-restore-check-$(date +%s)-$$"
cid=
cleanup(){ status=$?; if [[ -n "$cid" ]]; then docker rm -fv "$cid" >/dev/null 2>&1 || status=1; fi; rm -rf -- "$work" || status=1; exit "$status"; }
trap cleanup EXIT
trap 'exit 130' INT TERM
age -d -i "$AGE_IDENTITY" "$BACKUP_FILE" | tar -x -C "$work" --no-same-owner --no-same-permissions -- database.dump media.tar app-key database.list postgres-image created-at SHA256SUMS
(cd "$work"; checksum -c SHA256SUMS)
image=$(cat "$work/postgres-image")
# Use only a preinstalled trusted image; no arbitrary pull or host mount.
docker image inspect "$image" >/dev/null
cid=$(docker run --pull=never -d --name "$restore" --network none -e POSTGRES_PASSWORD="$(openssl rand -hex 24)" -e POSTGRES_DB=restore_check "$image")
for i in $(seq 1 60); do if docker exec "$cid" pg_isready -U postgres -d restore_check >/dev/null; then break; fi; sleep 2; done
docker exec "$cid" pg_isready -U postgres -d restore_check >/dev/null
docker exec -i "$cid" pg_restore -U postgres -d restore_check --no-owner --no-acl --exit-on-error <"$work/database.dump"
query(){ docker exec "$cid" psql -X -U postgres -d restore_check -v ON_ERROR_STOP=1 -At -c "$1"; }
docker exec "$cid" psql -X -U postgres -d restore_check -v ON_ERROR_STOP=1 -c 'SELECT count(*) AS websites FROM websites; SELECT count(*) AS articles FROM articles; SELECT count(*) AS users FROM users; SELECT count(*) AS migrations FROM migrations; SELECT count(*) AS media_assets FROM media_assets; SELECT status,count(*) FROM articles GROUP BY status ORDER BY status;'
if [[ -n "${EXPECTED_ARTICLE_COUNT:-}" ]]; then
 [[ "$(query 'SELECT count(*) FROM articles')" == "$EXPECTED_ARTICLE_COUNT" ]] || { echo 'Restored article count does not match expected snapshot.' >&2; exit 1; }
fi
mkdir "$work/restored-media"
tar -xf "$work/media.tar" -C "$work/restored-media" --no-same-owner --no-same-permissions
test -d "$work/restored-media/private"
test -d "$work/restored-media/public"
# Current article, library and generated media must be nonempty files.
query "SELECT image_path FROM articles WHERE image_path IS NOT NULL UNION SELECT path FROM media_assets UNION SELECT payload->>'path' FROM ai_outputs WHERE kind IN ('audio','audio_en','thumbnail') AND payload->>'path' IS NOT NULL UNION SELECT retained_translation->>'image_path' FROM articles WHERE retained_translation->>'image_path' IS NOT NULL" >"$work/references"
safe_path(){
 case "$1" in /*|../*|*/../*|*/..|..|./*|*/./*|*/.) echo 'Unsafe stored path' >&2; exit 1;; esac
}
checked=0
while IFS= read -r path; do
 [ -n "$path" ] || continue
 safe_path "$path"
 [[ -f "$work/restored-media/private/$path" && -s "$work/restored-media/private/$path" && ! -L "$work/restored-media/private/$path" ]] || { echo "Missing referenced media: $path" >&2; exit 1; }
 checked=$((checked+1))
done <"$work/references"
echo "Verified $checked distinct current private media paths."
# Verify the tenant boundary of current inline media references, including retained editions.
broken=$(query "WITH refs AS (SELECT website_id,jsonb_array_elements(CASE WHEN jsonb_typeof(inline_media::jsonb)='array' THEN inline_media::jsonb ELSE '[]'::jsonb END) AS entry FROM articles UNION ALL SELECT website_id,jsonb_array_elements(CASE WHEN jsonb_typeof(retained_translation::jsonb->'inline_media')='array' THEN retained_translation::jsonb->'inline_media' ELSE '[]'::jsonb END) AS entry FROM articles) SELECT count(*) FROM refs r WHERE NOT EXISTS (SELECT 1 FROM media_assets m WHERE m.website_id=r.website_id AND m.id::text=r.entry->>'asset_id')")
[[ "$broken" == 0 ]] || { echo "Missing or cross-tenant inline media references: $broken" >&2; exit 1; }
# Old revision files can predate media cleanup. Report separately; strict mode is opt-in.
query "SELECT DISTINCT snapshot->>'image_path' FROM article_revisions WHERE snapshot->>'image_path' IS NOT NULL AND snapshot->>'image_path'<>''" >"$work/history"
historical=0; missing=0
while IFS= read -r path; do
 [ -n "$path" ] || continue
 safe_path "$path"
 historical=$((historical+1))
 if [[ ! -f "$work/restored-media/private/$path" || ! -s "$work/restored-media/private/$path" || -L "$work/restored-media/private/$path" ]]; then missing=$((missing+1)); fi
done <"$work/history"
echo "Historical revision image paths: $historical; missing or invalid: $missing."
if [[ "${STRICT_HISTORICAL_MEDIA:-false}" == true && "$missing" != 0 ]]; then echo 'Historical media verification failed.' >&2; exit 1; fi
echo 'PASS: encrypted archive, database restore and referenced private media verified in an isolated environment.'
