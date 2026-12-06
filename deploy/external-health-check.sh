#!/usr/bin/env bash
# Run from an independent monitoring host. Operator supplies a trusted public HTTPS domain.
set -Eeuo pipefail
[[ $# -eq 1 ]] || { echo 'Usage: external-health-check.sh PUBLIC_DOMAIN' >&2; exit 2; }
domain="$1"
[[ "$domain" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ && "$domain" == *.* && "$domain" != *..* && ${#domain} -le 253 ]] || exit 2
# Require TLS, no redirects, no credentials, short timeouts. Only /up is requested.
status=$(curl --noproxy '*' --proto '=https' --tlsv1.2 --silent --show-error --connect-timeout 5 --max-time 15 --output /dev/null --write-out '%{http_code}' "https://$domain/up")
[[ "$status" == 200 ]] || { echo "Health probe failed: $domain returned HTTP $status" >&2; exit 1; }
echo "HTTPS health probe passed: $domain"
