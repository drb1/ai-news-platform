#!/bin/sh
set -eu
cd /var/www/html
# Do not start workers against an unavailable database or a pending schema.
while :; do
  if status="$(php artisan migrate:status --no-ansi --no-interaction 2>&1)" && ! printf '%s\n' "$status" | grep -q 'Pending'; then
    break
  fi
  sleep 10
done
exec "$@"
