#!/usr/bin/env bash
# Operator-run provisioning-to-deployment handoff. Docker + Compose must already be installed.
set -Eeuo pipefail
umask 077
here="$(cd -- "$(dirname -- "$0")" && pwd)"
usage(){ echo 'Usage: managed-install.sh SSH_HOST PROJECT ENV_DIRECTORY [--execute --confirm-host SSH_HOST]' >&2; exit 2; }
[[ $# -eq 3 || $# -eq 6 ]] || usage
host="$1"; project="$2"; envdir="$3"
[[ "$host" =~ ^[A-Za-z0-9][A-Za-z0-9.-]{0,127}$ && "$project" =~ ^[a-z0-9][a-z0-9_-]{0,47}$ ]] || usage
for f in app.env db.env release.env; do
  [[ -f "$envdir/$f" && ! -L "$envdir/$f" ]] || { echo 'Missing regular deployment environment file.' >&2; exit 1; }
done
for f in remote-install.sh remote-compose.yml remote-update.sh; do test -f "$here/$f"; done
# A trusted known_hosts record must be installed out of band. Never accept a new key automatically.
opts=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o ForwardAgent=no -o ConnectTimeout=10)
ssh "${opts[@]}" "$host" 'docker info >/dev/null && docker compose version >/dev/null'
if [[ $# -eq 3 ]]; then
 echo "Preflight passed for $host. No files uploaded, no installation started."
 exit 0
fi
[[ "$4" == --execute && "$5" == --confirm-host && "$6" == "$host" ]] || usage
# New private project directory only; never overwrite an existing installation.
dest=".news-platform/$project"
ssh "${opts[@]}" "$host" "umask 077; mkdir -p .news-platform; test ! -L .news-platform; mkdir '$dest'"
scp "${opts[@]}" "$envdir/app.env" "$envdir/db.env" "$envdir/release.env" "$here/remote-install.sh" "$here/remote-compose.yml" "$here/remote-update.sh" "$host:$dest/"
ssh "${opts[@]}" "$host" "cd '$dest' && chmod 600 app.env db.env release.env && chmod 700 remote-install.sh remote-update.sh && COMPOSE_PROJECT_NAME='$project' bash remote-install.sh"
echo 'Remote application installation command completed. Configure DNS/TLS, local owner and perform acceptance checks before activation.'
