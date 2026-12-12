#!/bin/bash
# Run on the Docker host, not in the application container.
set -Eeuo pipefail
umask 077
: "${APP_CONTAINER:?Set APP_CONTAINER}"
: "${DB_CONTAINER:?Set DB_CONTAINER}"
: "${BACKUP_DIR:?Set BACKUP_DIR (dedicated private directory)}"
: "${AGE_RECIPIENT:?Set public age encryption recipient}"
for cmd in docker age flock tar sha256sum openssl; do command -v "$cmd" >/dev/null; done
mkdir -p "$BACKUP_DIR"
here="$(cd -- "$(dirname -- "$0")" && pwd)"
source "$here/backup-replication.sh"
validate_backup_policy
reserve=$((15*1024*1024*1024))
require_space(){
 local need="$1" free
 free=$(df -PB1 -- "$BACKUP_DIR" | awk 'NR==2{print $4}')
 [[ "$free" =~ ^[0-9]+$ ]] && (( free >= need+reserve )) || {
  echo 'Insufficient capture disk space; replicate existing archives before another backup.' >&2
  return 1
 }
}
exec 9>"$BACKUP_DIR/.backup.lock"
flock -n 9 || { echo 'Backup already running' >&2; exit 1; }
work=$(mktemp -d "$BACKUP_DIR/.work.XXXXXX")
stamp=$(date -u +%Y%m%dT%H%M%SZ)
archive="$BACKUP_DIR/news-$stamp-$(openssl rand -hex 8).tar.age"
maintenance=0
paused=0
remote_dir=
cleanup(){
 status=$?
 if [ -n "$remote_dir" ]; then docker exec "$APP_CONTAINER" rm -rf -- "$remote_dir" >&2 || status=1; fi
 if [ "$paused" = 1 ]; then docker exec "$APP_CONTAINER" supervisorctl start news-ai scheduler >&2 || status=1; fi
 if [ "$maintenance" = 1 ]; then docker exec -u www-data "$APP_CONTAINER" php artisan up >&2 || status=1; fi
 rm -rf -- "$work"
 rm -f -- "$archive.partial"
 exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT TERM
# Refuse to take ownership of a manually paused site or a non-running process.
docker exec "$APP_CONTAINER" test ! -f /var/www/html/storage/framework/down
docker exec "$APP_CONTAINER" supervisorctl status | awk '$1 ~ /^(web|news-ai|scheduler)$/ && $2=="RUNNING"{n++} END{exit n!=3}'
db=$(docker exec -u www-data "$APP_CONTAINER" php -r 'require "/var/www/html/vendor/autoload.php";$a=require "/var/www/html/bootstrap/app.php";$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(config("database.default")!=="pgsql")exit(1);echo config("database.connections.pgsql.database");')
[[ "$db" =~ ^[A-Za-z0-9_-]+$ ]] || exit 1
# Check the DB container actually belongs to this installation using its network DNS.
app_host=$(docker exec -u www-data "$APP_CONTAINER" php -r 'require "/var/www/html/vendor/autoload.php";$a=require "/var/www/html/bootstrap/app.php";$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();echo config("database.connections.pgsql.host");')
db_ip=$(docker exec "$APP_CONTAINER" getent ahostsv4 "$app_host" | awk 'NR==1{print $1}')
docker inspect --format '{{range .NetworkSettings.Networks}}{{println .IPAddress}}{{end}}' "$DB_CONTAINER" | grep -Fxq "$db_ip"
docker exec "$DB_CONTAINER" sh -ec 'test "$POSTGRES_DB" = "$1"' sh "$db"
destination=$(docker exec -u www-data "$APP_CONTAINER" php artisan news:backup-destination --no-ansi)
case "$destination" in local|s3) ;; *) echo 'Unknown backup destination' >&2; exit 1;; esac
local_bytes=$(docker exec "$APP_CONTAINER" du -sb /var/www/html/storage/app/private /var/www/html/storage/app/public | awk '{n+=$1} END{printf "%.0f\n",n}')
[[ "$local_bytes" =~ ^[0-9]+$ ]]
require_space "$((2*local_bytes+2*1024*1024*1024))"
# Maintenance is intentional: stop all writers before capturing DB and media.
docker exec -u www-data "$APP_CONTAINER" php artisan down --retry=60
maintenance=1
docker exec -u www-data "$APP_CONTAINER" php artisan news:assert-no-bulk
paused=1
docker exec "$APP_CONTAINER" supervisorctl stop news-ai scheduler
# Apache must stay up for Swarm health checks; maintenance mode blocks ordinary requests.
# Allow in-flight requests to drain; operator must also stop external writers.
sleep 60
docker exec "$APP_CONTAINER" curl -fsS --max-time 5 http://127.0.0.1/up >/dev/null
echo 'Application healthy in maintenance mode.'
docker exec "$DB_CONTAINER" sh -ec 'pg_dump -U "$POSTGRES_USER" -d "$1" -Fc --no-owner --no-acl' sh "$db" >"$work/database.dump"
docker exec "$APP_CONTAINER" tar -C /var/www/html/storage/app -cf - private public >"$work/media.tar"
# Snapshot private object originals as part of the same encrypted media archive.
remote_dir=$(docker exec -u www-data "$APP_CONTAINER" mktemp -d /tmp/news-objects.XXXXXXXX)
docker exec -u www-data "$APP_CONTAINER" mkdir -m 700 "$remote_dir/private"
docker exec -u www-data "$APP_CONTAINER" php artisan news:objects-backup --destination="$remote_dir/private" --min-free-bytes="$reserve"
remote_bytes=$(docker exec "$APP_CONTAINER" du -sb "$remote_dir/private" | awk '{print $1}')
[[ "$remote_bytes" =~ ^[0-9]+$ ]]
require_space "$((2*remote_bytes+1024*1024*1024))"
docker exec "$APP_CONTAINER" tar -C "$remote_dir" -cf - private >"$work/objects.tar"
tar --concatenate --file "$work/media.tar" "$work/objects.tar"
rm -f -- "$work/objects.tar"
# APP_KEY is needed to decrypt credentials and MFA secrets. Capture it only inside encrypted bundle.
docker exec -u www-data "$APP_CONTAINER" php -r 'require "/var/www/html/vendor/autoload.php";$a=require "/var/www/html/bootstrap/app.php";$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();echo config("app.key");' >"$work/app-key"
test -s "$work/app-key"
docker exec -i "$DB_CONTAINER" sh -ec 'pg_restore --list' <"$work/database.dump" >"$work/database.list"
test -s "$work/database.list"
docker inspect --format '{{.Config.Image}}' "$DB_CONTAINER" >"$work/postgres-image"
printf '%s\n' "$stamp" >"$work/created-at"
(cd "$work"; sha256sum database.dump media.tar app-key database.list postgres-image created-at >SHA256SUMS)
capture_bytes=$(du -sb "$work" | awk '{print $1}')
require_space "$((capture_bytes+1024*1024*1024))"
tar -C "$work" -cf - database.dump media.tar app-key database.list postgres-image created-at SHA256SUMS | age -r "$AGE_RECIPIENT" -o "$archive.partial"
test -s "$archive.partial"
mv "$archive.partial" "$archive"
echo "Encrypted backup created: $archive"
# The verified internal checksums are already in the encrypted archive. Free scratch space before upload spooling.
rm -rf -- "$work"
# Resume service before network replication; the immutable encrypted archive is already safe.
docker exec "$APP_CONTAINER" rm -rf -- "$remote_dir"
remote_dir=
docker exec "$APP_CONTAINER" supervisorctl start news-ai scheduler
paused=0
docker exec -u www-data "$APP_CONTAINER" php artisan up
maintenance=0
if [ "$destination" = s3 ]; then
 replicate_backup "$archive"
else
bytes=$(stat -c '%s' "$archive")
sha=$(sha256sum "$archive" | awk '{print $1}')
# Record local archive before attempting remote upload. On remote-only installations omit the central ledger.
if [ "${RECORD_HOST_BACKUPS:-false}" = true ]; then
 docker exec -u www-data "$APP_CONTAINER" php artisan hosting:record-backup --archive="$(basename "$archive")" --sha256="$sha" --bytes="$bytes"
fi
 echo 'Local backup retained; no S3 destination configured.'
fi
