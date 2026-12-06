#!/usr/bin/env bash
# Dedicated host, only one reviewed publisher domain; ACME requires public DNS and ports 80/443.
set -Eeuo pipefail
umask 077
usage(){ echo 'Usage: configure-remote-tls.sh DOMAIN EXPECTED_PUBLIC_IPV4 [--execute --confirm-domain DOMAIN]' >&2; exit 2; }
[[ $# -eq 2 || $# -eq 5 ]] || usage
[[ $EUID -eq 0 ]] || exit 1
domain="$1"; expected="$2"
[[ "$domain" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ && "$domain" == *.* && "$domain" != *..* && ${#domain} -le 253 ]] || usage
[[ "$expected" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || usage
command -v caddy >/dev/null
command -v curl >/dev/null
mapfile -t answers < <(getent ahostsv4 "$domain" | awk '{print $1}' | sort -u)
[[ ${#answers[@]} -eq 1 && "${answers[0]}" == "$expected" ]] || { echo 'DNS A record does not uniquely match the expected IP.' >&2; exit 1; }
# Require an existing local application on the loopback-only port.
curl --noproxy '*' -fsS --max-time 10 -o /dev/null http://127.0.0.1:18080/up
if systemctl is-active --quiet caddy || ss -H -ltn '( sport = :80 or sport = :443 )' | grep -q .; then echo 'Existing web proxy/listeners; refusing to overwrite.' >&2; exit 1; fi
[[ $# -eq 2 ]] && { echo 'DNS, local health and unused TLS ports verified. No changes made.'; exit 0; }
[[ "$3" == --execute && "$4" == --confirm-domain && "$5" == "$domain" ]] || usage
# Do not replace a custom existing config. Preserve the distribution file and create a separate config.
config=/etc/caddy/news-platform.Caddyfile
[[ ! -e "$config" && ! -L "$config" && ! -e /etc/systemd/system/caddy.service.d/news-platform.conf ]] || { echo 'Existing managed proxy config; review manually.' >&2; exit 1; }
printf '%s {\n reverse_proxy 127.0.0.1:18080\n}\n' "$domain" >"$config"
chown root:caddy "$config"; chmod 640 "$config"
caddy validate --config "$config" --adapter caddyfile
install -d -m 0755 /etc/systemd/system/caddy.service.d
cat >/etc/systemd/system/caddy.service.d/news-platform.conf <<'CONF'
[Service]
ExecStart=
ExecStart=/usr/bin/caddy run --environ --config /etc/caddy/news-platform.Caddyfile --adapter caddyfile
ExecReload=
ExecReload=/usr/bin/caddy reload --config /etc/caddy/news-platform.Caddyfile --adapter caddyfile --force
CONF
systemctl daemon-reload
systemctl enable --now caddy
echo 'Caddy started. Verify HTTPS from an external host; certificate issuance is not guaranteed until ACME completes.'
