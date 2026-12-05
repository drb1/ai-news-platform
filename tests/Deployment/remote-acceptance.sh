#!/bin/bash
# Disposable CI-only two-installation acceptance. No live credentials or existing volumes.
set -Eeuo pipefail
umask 077
[[ "${GITHUB_ACTIONS:-}" == true && "${REMOTE_ACCEPTANCE_DISPOSABLE:-}" == true ]] || { echo 'Run only on an isolated GitHub-hosted acceptance runner.' >&2; exit 1; }
image=news-platform:ci
prefix="phase3-${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}"
net="$prefix-net"; control="$prefix-control"; remote="$prefix-remote"; cdb="$prefix-cdb"; rdb="$prefix-rdb"; proxy="$prefix-proxy"
work=$(mktemp -d)
cleanup(){
 status=$?
 if [ "$status" != 0 ]; then for name in "$control" "$remote" "$proxy"; do docker logs --tail 70 "$name" 2>&1 || true; done; fi
 for name in "$remote" "$control" "$proxy" "$rdb" "$cdb"; do docker rm -fv "$name" >/dev/null 2>&1 || true; done
 docker network rm "$net" >/dev/null 2>&1 || true
 rm -rf -- "$work"
 exit "$status"
}
trap cleanup EXIT
docker network create "$net" >/dev/null
# Real HTTPS with an ephemeral test CA; no disabling certificate validation.
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=control.phase3.test' -addext 'subjectAltName=DNS:control.phase3.test' -addext 'basicConstraints=critical,CA:TRUE' -keyout "$work/tls.key" -out "$work/tls.crt" 2>/dev/null
chmod 644 "$work/tls.crt"
cat >"$work/default.conf" <<EOF
server {
 listen 443 ssl;
 server_name control.phase3.test;
 ssl_certificate /tls/tls.crt;
 ssl_certificate_key /tls/tls.key;
 location / {
  proxy_pass http://$control:80;
  proxy_set_header Host control.phase3.test;
  proxy_set_header X-Forwarded-Proto https;
  proxy_set_header X-Forwarded-Port 443;
  proxy_set_header X-Forwarded-For \$remote_addr;
 }
}
EOF
# Start a temporary proxy first without resolving the backend until the app exists.
docker run -d --name "$proxy" --network "$net" --network-alias control.phase3.test --entrypoint sleep nginx:alpine 3600 >/dev/null
proxy_ip=$(docker inspect --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "$proxy")
for db in "$cdb" "$rdb"; do
 docker run -d --name "$db" --network "$net" -e POSTGRES_DB=news -e POSTGRES_USER=news -e POSTGRES_PASSWORD=ci-only-password postgres:16 >/dev/null
 for i in $(seq 1 60); do docker exec "$db" pg_isready -U news -d news >/dev/null && break; sleep 2; done
 docker exec "$db" pg_isready -U news -d news >/dev/null
done
secret=$(docker run --rm --entrypoint php "$image" -r 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));')
key(){ docker run --rm --entrypoint php "$image" -r 'echo "base64:".base64_encode(random_bytes(32));'; }
common=(-e APP_ENV=production -e APP_DEBUG=false -e DB_CONNECTION=pgsql -e DB_DATABASE=news -e DB_USERNAME=news -e DB_PASSWORD=ci-only-password -e CACHE_STORE=file -e SESSION_DRIVER=database -e QUEUE_CONNECTION=database -e RECAPTCHA_ENABLED=false -e DEMO_AI_ENABLED=false -e RUN_MIGRATIONS=true -e LOG_CHANNEL=stderr -e DEPLOYMENT_ROLE=staging)
docker run -d --name "$control" --network "$net" "${common[@]}" -e APP_KEY="$(key)" -e APP_URL=https://control.phase3.test -e PLATFORM_ADMIN_HOST=control.phase3.test -e PLATFORM_PUBLIC_HOST=platform.phase3.test -e DB_HOST="$cdb" -e TRUSTED_PROXIES="$proxy_ip" -e REMOTE_SIGNING_SECRET_KEY="$secret" "$image" >/dev/null
wait_app(){ for i in $(seq 1 90); do docker exec "$1" curl -fsS http://127.0.0.1/up >/dev/null 2>&1 && return 0; sleep 2; done; return 1; }
wait_app "$control"
# Replace sleeping proxy process in place, retaining the exact trusted IP.
docker cp "$work/tls.crt" "$proxy:/tmp/tls.crt"
docker cp "$work/tls.key" "$proxy:/tmp/tls.key"
docker exec "$proxy" mkdir -p /tls
docker exec "$proxy" mv /tmp/tls.crt /tmp/tls.key /tls/
docker cp "$work/default.conf" "$proxy:/etc/nginx/conf.d/default.conf"
docker exec "$proxy" nginx
# Create fixtures only in the disposable central database. Output token to a private file.
docker exec -i -u www-data "$control" php >"$work/enrollment.env" <<'PHP'
<?php
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$plan=App\Models\Plan::create(['code'=>'acceptance','name'=>'Acceptance','features'=>['cms','ai.summary'],'website_limit'=>1,'editor_limit'=>3,'active'=>true]);
$org=App\Models\Organisation::create(['name'=>'Remote acceptance','slug'=>'remote-acceptance']);
$secret=bin2hex(random_bytes(32));$server=App\Models\RemoteServer::create(['name'=>'Disposable remote','installation_id'=>(string)Illuminate\Support\Str::uuid(),'token_hash'=>hash('sha256',$secret)]);
App\Models\Website::create(['organisation_id'=>$org->id,'name'=>'Remote acceptance','domain'=>'publisher.phase3.test','active'=>false,'remote_server_id'=>$server->id]);
App\Models\Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now(),'ai_mode'=>'disabled']);
echo 'REMOTE_INSTALLATION_TOKEN='.$server->installation_id.'.'.$secret.PHP_EOL;
echo 'REMOTE_SIGNING_PUBLIC_KEY='.app(App\Hosting\RemoteLease::class)->publicKey().PHP_EOL;
PHP
unset secret
docker run -d --name "$remote" --network "$net" "${common[@]}" --env-file "$work/enrollment.env" -e APP_KEY="$(key)" -e APP_URL=https://publisher.phase3.test -e PLATFORM_ADMIN_HOST=remote-admin.phase3.test -e PLATFORM_PUBLIC_HOST=remote-platform.phase3.test -e DB_HOST="$rdb" -e REMOTE_INSTALLATION_MODE=true -e REMOTE_CONTROL_URL=https://control.phase3.test -e REMOTE_PUBLISHER_DOMAIN=publisher.phase3.test -e NEWS_RELEASE_VERSION=acceptance -v "$work/tls.crt:/etc/ssl/certs/ca-certificates.crt:ro" "$image" >/dev/null
wait_app "$remote"
artisan(){ docker exec -u www-data "$remote" php artisan "$@"; }
artisan platform:remote-sync --initialize
# Real signed lease, real independent databases, real HTTP application routes.
docker exec -i -u www-data "$remote" php <<'PHP'
<?php
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$site=App\Models\Website::sole();
if($site->active||$site->remote_server_id||!App\Models\Licence::sole()->isActive()||App\Models\RemoteServer::count())exit(1);
$user=App\Models\User::create(['name'=>'Acceptance editor','email'=>'acceptance@example.test','password'=>Illuminate\Support\Str::random(40)]);
$site->members()->attach($user->id,['role'=>'owner']);
app(App\Tenancy\CurrentSite::class)->run($site,function()use($site,$user){
 $category=App\Models\Category::firstOrFail();
 App\Models\Article::create(['title'=>'Remote-only acceptance story','body'=>'Dedicated installation test','slug'=>'remote-only','category_id'=>$category->id,'user_id'=>$user->id,'status'=>'published','published_at'=>now()->subMinute()]);
});
$site->update(['active'=>true]);
PHP
docker exec "$remote" curl -fsS -H 'Host: publisher.phase3.test' http://127.0.0.1/news/remote-only >"$work/remote-story.html"
grep -q 'Remote-only acceptance story' "$work/remote-story.html"
test "$(docker exec "$control" curl -s -o /dev/null -w '%{http_code}' -H 'Host: publisher.phase3.test' http://127.0.0.1/news/remote-only)" = 404
# Direct HTTP spoof must fail, even with forged forwarded headers.
test "$(docker exec "$remote" curl -s -o /dev/null -w '%{http_code}' -H 'Host: control.phase3.test' -H 'X-Forwarded-Proto: https' -X POST "http://$control/platform-admin/remote-heartbeat")" = 403
check_lease(){
 docker exec -u www-data "$remote" php -r 'require "vendor/autoload.php";$a=require "bootstrap/app.php";$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();exit(App\Models\Licence::sole()->isActive()===($argv[1]==="yes")?0:1);' "$1"
}
# Stop TLS listener without altering the signed lease or private data.
docker exec "$proxy" nginx -s stop
for i in $(seq 1 20); do docker exec "$proxy" test ! -e /var/run/nginx.pid && break; sleep 1; done
docker exec "$proxy" test ! -e /var/run/nginx.pid
if artisan platform:remote-sync; then echo 'Unexpected heartbeat success during outage' >&2; exit 1; fi
check_lease yes
docker exec "$remote" curl -fsS -H 'Host: publisher.phase3.test' http://127.0.0.1/news/remote-only >/dev/null
docker exec "$proxy" nginx
# Suspend / restore on central, then synchronize.
toggle(){
 docker exec -u www-data "$control" php -r 'require "vendor/autoload.php";$a=require "bootstrap/app.php";$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();App\Models\RemoteServer::sole()->update(["enabled"=>$argv[1]==="yes"]);' "$1"
}
toggle no; artisan platform:remote-sync; check_lease no
docker exec "$remote" curl -fsS -H 'Host: publisher.phase3.test' http://127.0.0.1/news/remote-only >/dev/null
toggle yes; artisan platform:remote-sync; check_lease yes
docker exec -u www-data "$control" php -r 'require "vendor/autoload.php";$a=require "bootstrap/app.php";$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$s=App\Models\RemoteServer::sole();if(!$s->last_seen_at||$s->version!=="acceptance"||!$s->metrics["database_healthy"]||Illuminate\Support\Facades\DB::table("articles")->count()!==0)exit(1);'
# Backup verification on the remote installation itself.
age-keygen -o "$work/backup-key" 2>/dev/null
export AGE_RECIPIENT="$(age-keygen -y "$work/backup-key")" AGE_IDENTITY="$work/backup-key"
export APP_CONTAINER="$remote" DB_CONTAINER="$rdb" BACKUP_DIR="$work/backups"
bash deploy/backup.sh
export BACKUP_FILE="$(find "$BACKUP_DIR" -name 'news-*.tar.age' -print -quit)"
bash deploy/verify-backup.sh
artisan platform:remote-report --backup-sha="$(sha256sum "$BACKUP_FILE" | awk '{print $1}')"
artisan platform:remote-sync
docker exec -u www-data "$control" php -r 'require "vendor/autoload.php";$a=require "bootstrap/app.php";$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(empty(App\Models\RemoteServer::sole()->operation_report["backup_sha256"]))exit(1);'
echo 'PASS: independent production containers, HTTPS enrollment, tenant isolation, outage, suspension, recovery and encrypted remote backup.'
