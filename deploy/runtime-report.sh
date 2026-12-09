#!/bin/sh
set -eu
echo '===== Apache PHP OPcache (web SAPI) ====='
curl --noproxy '*' --fail --silent --show-error --max-time 5 http://127.0.0.1:18081/opcache.php
echo '===== Apache process memory (KiB) ====='
echo 'PID RSS PSS'
for dir in /proc/[0-9]*; do
  [ "$(cat "$dir/comm" 2>/dev/null || true)" = apache2 ] || continue
  if [ -r "$dir/smaps_rollup" ]; then
    awk -v pid="${dir##*/}" '/^Rss:/ {r=$2} /^Pss:/ {p=$2} END {if(r!="") print pid,r,p}' "$dir/smaps_rollup" 2>/dev/null || true
  fi
done
echo '===== Apache effective configuration ====='
apache2ctl -t -D DUMP_RUN_CFG 2>&1
echo '===== Worker configuration ====='
grep -hE '^[[:space:]]*(StartServers|MinSpareServers|MaxSpareServers|MaxRequestWorkers|ServerLimit|MaxConnectionsPerChild)[[:space:]]' /etc/apache2/mods-enabled/mpm_prefork.conf /etc/apache2/conf-enabled/news-runtime-workers.conf 2>/dev/null || true

echo '===== HTTP compression configuration ====='
printf 'Mode: %s\n' "${HTTP_COMPRESSION_MODE:-legacy}"
apache2ctl -M 2>&1 | grep -E 'deflate_module|filter_module|brotli_module' || true
for f in /etc/apache2/mods-enabled/deflate.conf /etc/apache2/conf-enabled/news-http-compression.conf; do
  if [ -f "$f" ]; then printf 'Enabled: %s\n' "$f"; fi
done
