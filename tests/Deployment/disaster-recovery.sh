#!/bin/bash
# Local-only recovery rehearsal; never run against a live installation.
set -Eeuo pipefail
umask 077
[[ "${GITHUB_ACTIONS:-}" == true && "${RECOVERY_ACCEPTANCE_DISPOSABLE:-}" == true ]] || { echo 'Disposable GitHub runner required' >&2; exit 1; }
work=$(mktemp -d)
restore="recovery-ci-${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}"
cleanup(){
 status=$?
 if [[ "$status" != 0 ]]; then docker logs --tail 30 "$restore" 2>/dev/null || true; fi
 docker rm -fv "$restore" >/dev/null 2>&1 || true
 rm -rf -- "$work"
 exit "$status"
}
trap cleanup EXIT
docker exec -e RECOVERY_ACCEPTANCE_DISPOSABLE=true -u www-data news-app php tests/Deployment/recovery-fixture.php seed
age-keygen -o "$work/key" 2>/dev/null
age-keygen -o "$work/wrong-key" 2>/dev/null
export AGE_RECIPIENT="$(age-keygen -y "$work/key")" AGE_IDENTITY="$work/key"
export APP_CONTAINER=news-app DB_CONTAINER=news-db BACKUP_DIR="$work/backups"
export RECORD_HOST_BACKUPS=false BACKUP_KEEP_LOCAL=true
bash deploy/backup.sh
export BACKUP_FILE="$(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'news-*.tar.age' -print -quit)"
test -s "$BACKUP_FILE"
bash deploy/verify-backup.sh
reject(){
 local archive="$1" key="$2" expected="$3"
 if BACKUP_FILE="$archive" AGE_IDENTITY="$key" bash deploy/verify-backup.sh >"$work/reject.log" 2>&1; then
  echo "Unexpected recovery success: $expected" >&2; exit 1
 fi
 if ! grep -Eqi "$expected" "$work/reject.log"; then cat "$work/reject.log" >&2; exit 1; fi
 echo "PASS: rejected $expected"
}
# Wrong identity and truncated encrypted file must fail authentication.
reject "$BACKUP_FILE" "$work/wrong-key" 'no identity matched|no identity|incorrect identity'
head -c "$(( $(stat -c '%s' "$BACKUP_FILE") / 2 ))" "$BACKUP_FILE" >"$work/truncated.age"
reject "$work/truncated.age" "$work/key" 'truncated|unexpected EOF|unexpected end|failed to decrypt|authentication'
mkdir "$work/extracted" "$work/media"
age -d -i "$work/key" "$BACKUP_FILE" | tar -xf - -C "$work/extracted" --no-same-owner --no-same-permissions
(cd "$work/extracted"; sha256sum -c SHA256SUMS)
tar -xf "$work/extracted/media.tar" -C "$work/media" --no-same-owner --no-same-permissions
# Re-encrypt a modified internal archive without updating its checksum.
cp "$work/extracted/media.tar" "$work/original-media.tar"
printf 'corruption' >>"$work/extracted/media.tar"
tar -C "$work/extracted" -cf - database.dump media.tar app-key database.list postgres-image created-at SHA256SUMS | age -r "$AGE_RECIPIENT" -o "$work/bad-checksum.age"
reject "$work/bad-checksum.age" "$work/key" 'media.tar: FAILED|checksum did NOT match'
mv "$work/original-media.tar" "$work/extracted/media.tar"
# A correctly checksummed archive with a missing referenced original must also fail.
mkdir "$work/missing"
cp -a "$work/media/." "$work/missing/"
missing=$(find "$work/missing/private/sites" -type f -name 'recovery-alpha.webp' -print -quit)
test -n "$missing"; rm -- "$missing"
tar -C "$work/missing" -cf "$work/extracted/media.tar" private public
(cd "$work/extracted"; sha256sum database.dump media.tar app-key database.list postgres-image created-at >SHA256SUMS)
tar -C "$work/extracted" -cf - database.dump media.tar app-key database.list postgres-image created-at SHA256SUMS | age -r "$AGE_RECIPIENT" -o "$work/missing-media.age"
reject "$work/missing-media.age" "$work/key" 'Missing referenced media'
# Start a fresh network-isolated PostgreSQL and verify the restored data through
# the application itself, using the backed-up key. No production data or credentials.
docker run --pull=never -d --name "$restore" --network none -e POSTGRES_PASSWORD=ci-recovery-only -e POSTGRES_DB=restore_check postgres:16 >/dev/null
for i in $(seq 1 60); do docker exec "$restore" pg_isready -U postgres -d restore_check >/dev/null && break; sleep 2; done
docker exec "$restore" pg_isready -U postgres -d restore_check >/dev/null
docker exec -i "$restore" pg_restore -U postgres -d restore_check --no-owner --no-acl --exit-on-error <"$work/extracted/database.dump"
docker run --rm --network "container:$restore" --entrypoint php \
 -e APP_ENV=production -e APP_DEBUG=false -e APP_URL=http://platform.example.test \
 -e APP_KEY="$(cat "$work/extracted/app-key")" -e RECOVERY_ACCEPTANCE_DISPOSABLE=true \
 -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=restore_check -e DB_USERNAME=postgres -e DB_PASSWORD=ci-recovery-only \
 -v "$work/media:/recovery:ro" news-platform:ci tests/Deployment/recovery-fixture.php verify
# Original application remains online and unchanged by recovery checks.
curl -fsS -H 'Host: alpha.sites.example.test' http://127.0.0.1:18080/en/news/shared-english >"$work/original.html"
grep -q 'Alpha exclusive English marker' "$work/original.html"
! grep -q 'Beta exclusive English marker' "$work/original.html"
echo 'PASS: populated backup, negative archive tests, isolated application-level recovery and source availability.'
