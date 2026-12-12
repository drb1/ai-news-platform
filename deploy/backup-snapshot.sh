#!/bin/bash
# Sourced by backup.sh. PostgreSQL MVCC snapshot shared by pg_dump and media inventory.
# Only the read-only snapshot exporter is closed on failure; never stop application services.
capture_database_snapshot() (
 set -Eeuo pipefail
 coproc BACKUP_SNAPSHOT {
  docker exec -i "$DB_CONTAINER" sh -ec 'exec psql -X -qAt -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$1"' sh "$db"
 }
 exporter_pid=$BACKUP_SNAPSHOT_PID
 exec {exporter_in}>&"${BACKUP_SNAPSHOT[1]}"
 exec {exporter_out}<&"${BACKUP_SNAPSHOT[0]}"
 close_snapshot(){
  local result=$?
  trap - EXIT
  printf 'ROLLBACK;\n\\q\n' >&"$exporter_in" 2>/dev/null || true
  exec {exporter_in}>&-
  exec {exporter_out}<&-
  wait "$exporter_pid" || result=1
  exit "$result"
 }
 trap close_snapshot EXIT
 printf "BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;\nSET LOCAL lock_timeout='5s';\nSET LOCAL idle_in_transaction_session_timeout='30min';\nSELECT pg_export_snapshot();\n" >&"$exporter_in"
 IFS= read -r -t 30 snapshot <&"$exporter_out"
 [[ "$snapshot" =~ ^[0-9A-Fa-f]+-[0-9A-Fa-f]+-[0-9]+$ ]] || { echo 'PostgreSQL snapshot ID unavailable.' >&2; exit 1; }
 docker exec "$DB_CONTAINER" sh -ec 'exec pg_dump -U "$POSTGRES_USER" -d "$1" -Fc --no-owner --no-acl --lock-wait-timeout=5s --snapshot="$2"' sh "$db" "$snapshot" >"$work/database.dump"
 docker exec -i "$DB_CONTAINER" sh -ec 'exec psql -X -qAt -v ON_ERROR_STOP=1 -v snapshot="$2" -U "$POSTGRES_USER" -d "$1"' sh "$db" "$snapshot" >"$work/media-references.jsonl" <<'SQL'
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET TRANSACTION SNAPSHOT :'snapshot';
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='120s';
WITH paths AS (
 SELECT image_path AS path FROM articles WHERE image_path IS NOT NULL
 UNION SELECT path FROM media_assets WHERE path IS NOT NULL
 UNION SELECT payload->>'path' FROM ai_outputs WHERE kind IN ('audio','audio_en','thumbnail') AND payload->>'path' IS NOT NULL
 UNION SELECT retained_translation->>'image_path' FROM articles WHERE retained_translation->>'image_path' IS NOT NULL
 UNION SELECT snapshot->>'image_path' FROM article_revisions WHERE snapshot->>'image_path' LIKE 'sites/%/objects/%'
)
SELECT json_build_object('path',path)::text FROM paths WHERE path<>'' ORDER BY path;
WITH refs AS (
 SELECT website_id,jsonb_array_elements(CASE WHEN jsonb_typeof(inline_media::jsonb)='array' THEN inline_media::jsonb ELSE '[]'::jsonb END) AS entry FROM articles
 UNION ALL SELECT website_id,jsonb_array_elements(CASE WHEN jsonb_typeof(retained_translation::jsonb->'inline_media')='array' THEN retained_translation::jsonb->'inline_media' ELSE '[]'::jsonb END) FROM articles
)
SELECT json_build_object('broken_inline',count(*))::text FROM refs r WHERE NOT EXISTS (SELECT 1 FROM media_assets m WHERE m.website_id=r.website_id AND m.id::text=r.entry->>'asset_id');
COMMIT;
SQL
 test -s "$work/database.dump"
 test -s "$work/media-references.jsonl"
 printf 'COMMIT;\n\\q\n' >&"$exporter_in"
 exec {exporter_in}>&-
 exec {exporter_out}<&-
 trap - EXIT
 wait "$exporter_pid"
)
