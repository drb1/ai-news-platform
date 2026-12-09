#!/bin/sh
# Staging-only, read-only GET probe; never prints response bodies/cookies.
set -eu
umask 077
BASE="${1:-}"
HOST="${2:-}"
case "$BASE" in http://*|https://*) ;; *) echo "Usage: sh deploy/compression-check.sh BASE_URL [HOST_HEADER]" >&2; exit 2;; esac
BASE="${BASE%/}"
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT HUP INT TERM
fetch() {
  label=$1; path=$2; encoding=$3; shift 3
  if [ -n "$HOST" ]; then set -- -H "Host: $HOST" "$@"; fi
  result=$(curl --noproxy '*' --silent --show-error --max-time 15 \
    -H "Accept-Encoding: $encoding" "$@" \
    -D "$TMP/$label.headers" -o "$TMP/$label.body" \
    -w '%{http_code} %{size_download} %{time_starttransfer}' "$BASE$path")
  status=$(printf '%s' "$result" | cut -d' ' -f1)
  case "$status" in 2??|3??) ;; *) echo "$label unexpected HTTP $status" >&2; exit 1;; esac
  if [ "$label" != login ] && [ "$status" != 200 ]; then echo "$label expected HTTP 200" >&2; exit 1; fi
  printf '%-23s %s\n' "$label" "$result"
}
compressed() {
  grep -iq '^Content-Encoding:[[:space:]]*gzip[[:space:]]*$' "$TMP/$1.headers" &&
    gzip -t "$TMP/$1.body" ||
    { echo "$1 expected valid gzip" >&2; exit 1; }
}
identity() {
  if grep -i '^Content-Encoding:' "$TMP/$1.headers" | grep -viq '^Content-Encoding:[[:space:]]*identity[[:space:]]*$'; then
    echo "$1 must not be compressed" >&2; exit 1
  fi
}
echo 'Probe                   HTTP wire-body-bytes TTFB-seconds'
fetch home_identity / identity
identity home_identity
fetch home_gzip / gzip
compressed home_gzip
fetch english_gzip /en gzip
compressed english_gzip
fetch home_cookie / gzip -H 'Cookie: compression_probe=1'
identity home_cookie
fetch home_authorization / gzip -H 'Authorization: Bearer compression-probe-not-a-credential'
identity home_authorization
fetch home_query '/?page=1' gzip
identity home_query
fetch login /reader/login gzip
identity login
fetch css_identity /css/news.css identity
identity css_identity
fetch css_gzip /css/news.css gzip
compressed css_gzip
gzip -dc "$TMP/css_gzip.body" > "$TMP/css.decoded"
cmp "$TMP/css.decoded" "$TMP/css_identity.body"
echo 'PASS: negotiated gzip, both editions, cookie/auth/query/login bypass, CSS integrity.'
