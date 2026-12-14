#!/usr/bin/env bash
# Operator-only, limited HTTPS probe. Never activates a publisher or serves its content.
set -euo pipefail
umask 077
ID="${1:-}"
MODE="${2:---preview}"
[[ "$ID" =~ ^[1-9][0-9]{0,17}$ ]] || { echo "Specify a numeric website ID." >&2; exit 1; }
[[ "$MODE" == --preview || "$MODE" == --apply || "$MODE" == --remove || "$MODE" == --remove-if-obsolete ]] || exit 1
BASE=/etc/dokploy/traefik
DIR="$BASE/dynamic"
KEY="news-pending-probe-$ID"
FILE="$DIR/$KEY.yml"
APP_SERVICE=news-platform-news-platform-lkjt1j
exec 9>/var/lock/news-domain-reconcile.lock
flock -n 9 || { echo "Another reconciliation is running; retry." >&2; exit 1; }
APP=$(docker ps --filter "name=$APP_SERVICE" --format '{{.ID}}' | head -n 1)
[[ -n "$APP" ]] || exit 1
if [[ "$MODE" == --remove-if-obsolete ]]; then
    # Read fresh inventory while holding the existing host routing lock.
    INVENTORY=$(docker exec "$APP" php artisan platform:pending-domain-inventory --no-ansi)
    if ! python3 -c '
import json,sys
p=json.load(sys.stdin)
assert p["mode"]=="read_only" and isinstance(p["domains"],list)
rows=[r for r in p["domains"] if r["website_id"]==int(sys.argv[1])]
assert len(rows)<=1
sys.exit(0 if not rows or rows[0]["status"] in ("EXPIRED","INELIGIBLE") else 3)
' "$ID" <<< "$INVENTORY"; then
        echo "PROBE_CLEANUP_BLOCKED"
        exit 1
    fi
    MODE=--remove
fi
if [[ "$MODE" == --remove ]]; then
    docker exec "$APP" php artisan platform:pending-domain-tls --website="$ID" --clear --no-ansi
    [[ ! -L "$FILE" ]] || exit 1
    if [[ -f "$FILE" ]]; then
        grep -Fxq "# Managed by news-pending-domain-probe; website=$ID" "$FILE" || exit 1
        rm -- "$FILE"
    fi
    echo "PROBE_ROUTE_REMOVED"
    exit 0
fi
[[ -r /etc/news-domain-reconcile.env ]] || { echo "Missing verified origin configuration." >&2; exit 1; }
ORIGIN=$(sed -n 's/^NEWS_ORIGIN_IPV4=//p' /etc/news-domain-reconcile.env)
ip -4 -o addr show scope global | awk '{print $4}' | cut -d/ -f1 | grep -Fxq "$ORIGIN" || { echo "Origin IP is not assigned locally." >&2; exit 1; }
if [[ "$MODE" == --apply ]]; then
    docker exec "$APP" php artisan platform:pending-domain-tls --website="$ID" --clear --no-ansi
fi
TMP=$(mktemp "$BASE/.pending-probe.XXXXXX")
PLAN=$(mktemp)
ROUTES=$(mktemp)
trap 'rm -f "$TMP" "$PLAN" "$ROUTES"' EXIT
if ! docker exec "$APP" php artisan platform:pending-domain-probe "$ID" --origin-ip="$ORIGIN" --no-ansi > "$PLAN"; then
    cat "$PLAN"
    exit 1
fi
read -r HOST PROOF < <(python3 - "$PLAN" "$ID" <<'PY'
import json, re, sys
p=json.load(open(sys.argv[1]))
host=p.get("hostname","")
proof=p.get("expected_proof","")
assert p["status"]=="DNS_READY" and p["website_id"]==int(sys.argv[2])
assert p["probe_path"]=="/.well-known/news-platform-domain-probe"
assert len(host)<=238 and re.fullmatch(r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*",host)
assert re.fullmatch(r"[a-f0-9]{64}",proof)
print(host,proof)
PY
)
# Collect inventory before reading it, so an unsuccessful find or Docker
# command cannot silently produce an empty conflict scan.
find "$DIR" \( -type l -o -type f \( -iname '*.yml' -o -iname '*.yaml' -o -iname '*.toml' \) \) -print0 > "$ROUTES"
while IFS= read -r -d '' other; do
    [[ ! -L "$other" ]] || { echo "Routing symlink requires review." >&2; exit 1; }
    [[ "$other" == "$FILE" ]] && continue
    if grep -Fiq -- "$HOST" "$other"; then
        echo "Existing routing reference requires review: $other" >&2
        exit 1
    else
        [[ $? == 1 ]] || exit 1
    fi
done < "$ROUTES"
SERVICES=$(docker service ls --format '{{.ID}}')
while IFS= read -r service; do
    [[ -n "$service" ]] || continue
    labels=$(docker service inspect "$service" --format '{{json .Spec.Labels}} {{json .Spec.TaskTemplate.ContainerSpec.Labels}}')
    if grep -Fiq -- "$HOST" <<< "$labels"; then
        echo "Existing Docker service label requires review." >&2
        exit 1
    fi
done <<< "$SERVICES"
CONTAINERS=$(docker ps --format '{{.ID}}')
while IFS= read -r container; do
    [[ -n "$container" ]] || continue
    labels=$(docker inspect "$container" --format '{{json .Config.Labels}}')
    if grep -Fiq -- "$HOST" <<< "$labels"; then
        echo "Existing Docker container label requires review." >&2
        exit 1
    fi
done <<< "$CONTAINERS"
cat > "$TMP" <<YAML
# Managed by news-pending-domain-probe; website=$ID
http:
  routers:
    $KEY:
      rule: "Host(\`$HOST\`) && Path(\`/.well-known/news-platform-domain-probe\`)"
      entryPoints:
        - websecure
      service: $KEY
      tls:
        certResolver: letsencrypt
        domains:
          - main: "$HOST"
  services:
    $KEY:
      loadBalancer:
        passHostHeader: true
        servers:
          - url: "http://$APP_SERVICE:80"
YAML
[[ ! -L "$FILE" ]] || exit 1
if [[ -e "$FILE" ]] && ! cmp -s "$FILE" "$TMP"; then
    echo "Existing probe differs. Review and explicitly remove it first." >&2
    exit 1
fi
echo "PENDING_HOST=$HOST"
cat "$TMP"
if [[ "$MODE" == --preview ]]; then
    echo "PREVIEW=PASS; no files changed"
    exit 0
fi
if [[ ! -e "$FILE" ]]; then
    chmod 644 "$TMP"
    mv "$TMP" "$FILE"
fi
# Strict TLS verification: never use -k, follow redirects, or fetch an arbitrary DNS destination.
probe() {
    local actual
    actual=$(curl --disable --proto '=https' --silent --show-error --fail --noproxy '*' --max-time 12 --max-filesize 1024 --write-out '\n%{http_code}' \
        --resolve "$HOST:443:$1" "https://$HOST/.well-known/news-platform-domain-probe") || return 1
    local expected
    expected=$(printf '%s\n200' "$PROOF")
    [[ "$actual" == "$expected" ]]
}
if probe 127.0.0.1 && probe "$ORIGIN"; then
    # Recheck the exact request and DNS before declaring success.
    docker exec "$APP" php artisan platform:pending-domain-probe "$ID" --origin-ip="$ORIGIN" --no-ansi > "$PLAN"
    python3 - "$PLAN" "$HOST" "$PROOF" <<'PY'
import json, sys
p=json.load(open(sys.argv[1]))
assert p["status"]=="DNS_READY" and p["hostname"]==sys.argv[2] and p["expected_proof"]==sys.argv[3]
PY
    docker exec "$APP" php artisan platform:pending-domain-tls --website="$ID" --origin-ip="$ORIGIN" --record="$PROOF" --no-ansi
    echo "TLS_PROBE=PASS"
else
    echo "TLS_PROBE=PENDING_OR_FAILED; retry after checking ACME logs"
    exit 2
fi
echo "Canonical domain unchanged. No activation performed."
