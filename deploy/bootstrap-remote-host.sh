#!/usr/bin/env bash
# Fresh dedicated Ubuntu 24.04 VPS only. No arbitrary downloaded shell scripts.
set -Eeuo pipefail
umask 077
usage(){ echo 'Usage: bootstrap-remote-host.sh [--execute --confirm-fresh-host]' >&2; exit 2; }
[[ $# -eq 0 || ( $# -eq 2 && "$1" == --execute && "$2" == --confirm-fresh-host ) ]] || usage
[[ $EUID -eq 0 ]] || { echo 'Root is required.' >&2; exit 1; }
. /etc/os-release
[[ "${ID:-}" == ubuntu && "${VERSION_ID:-}" == 24.04 ]] || { echo 'Only Ubuntu 24.04 is supported.' >&2; exit 1; }
if command -v docker >/dev/null && docker ps -aq | grep -q .; then echo 'Existing Docker containers found; refusing bootstrap.' >&2; exit 1; fi
if ss -H -ltn '( sport = :80 or sport = :443 or sport = :18080 )' | grep -q .; then echo 'Existing HTTP or application listeners; refusing bootstrap.' >&2; exit 1; fi
if [[ $# -eq 0 ]]; then echo 'Fresh-host preflight passed. Would install distribution Docker, Compose v2 and Caddy; no changes made.'; exit 0; fi
export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y --no-install-recommends docker.io docker-compose-v2 caddy ca-certificates
# Caddy may start its distribution default page. Keep it disabled until reviewed DNS/TLS setup.
systemctl disable --now caddy
systemctl enable --now docker
docker info >/dev/null
docker compose version
echo 'Docker and Compose ready. Configure registry access, SSH, cloud firewall and deployment secrets before running managed-install.sh.'
