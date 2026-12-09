#!/bin/sh
set -eu
# Optional trial limits, intentionally leave image defaults when unset.
bounded_number() {
  case "$2" in ''|*[!0-9]*) echo "$1 must be an integer" >&2; exit 1;; esac
  if [ "$(printf '%s' "$2" | wc -c)" -gt 6 ] || [ "$2" -lt "$3" ] || [ "$2" -gt "$4" ]; then
    echo "$1 outside permitted range $3-$4" >&2; exit 1
  fi
}
rm -f /etc/apache2/conf-enabled/news-runtime-workers.conf /etc/apache2/conf-available/news-runtime-workers.conf "$PHP_INI_DIR/conf.d/zz-news-runtime.ini"
if [ -n "${APACHE_MAX_REQUEST_WORKERS:-}" ]; then
  bounded_number APACHE_MAX_REQUEST_WORKERS "$APACHE_MAX_REQUEST_WORKERS" 8 150
  printf 'MaxRequestWorkers %s\n' "$APACHE_MAX_REQUEST_WORKERS" > /etc/apache2/conf-available/news-runtime-workers.conf
  a2enconf news-runtime-workers >/dev/null
fi
if [ -n "${PHP_OPCACHE_MEMORY_MB:-}" ]; then
  bounded_number PHP_OPCACHE_MEMORY_MB "$PHP_OPCACHE_MEMORY_MB" 128 512
  printf 'opcache.memory_consumption=%s\n' "$PHP_OPCACHE_MEMORY_MB" >> "$PHP_INI_DIR/conf.d/zz-news-runtime.ini"
fi
if [ -n "${PHP_OPCACHE_MAX_FILES:-}" ]; then
  bounded_number PHP_OPCACHE_MAX_FILES "$PHP_OPCACHE_MAX_FILES" 10000 100000
  printf 'opcache.max_accelerated_files=%s\n' "$PHP_OPCACHE_MAX_FILES" >> "$PHP_INI_DIR/conf.d/zz-news-runtime.ini"
fi
case "${RUNTIME_DIAGNOSTICS:-false}" in
  true) a2enconf news-runtime-diagnostics >/dev/null ;;
  false) a2disconf news-runtime-diagnostics >/dev/null 2>&1 || true ;;
  *) echo 'RUNTIME_DIAGNOSTICS must be true or false.' >&2; exit 1 ;;
esac
# Keep the existing image compression behavior unless explicitly selected.
case "${HTTP_COMPRESSION_MODE:-legacy}" in
  legacy) a2disconf news-http-compression >/dev/null 2>&1 || true ;;
  safe)
    a2enmod filter deflate headers >/dev/null
    # a2enmod can install Debian's broad MIME-based filter; remove that
    # symlink, not the module or packaged configuration.
    rm -f /etc/apache2/mods-enabled/deflate.conf
    a2enconf news-http-compression >/dev/null
    ;;
  off)
    a2disconf news-http-compression >/dev/null 2>&1 || true
    rm -f /etc/apache2/mods-enabled/deflate.conf
    ;;
  *) echo 'HTTP_COMPRESSION_MODE must be legacy, safe or off.' >&2; exit 1 ;;
esac
apache2ctl configtest
