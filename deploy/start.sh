#!/bin/sh
set -eu
cd /var/www/html
: "${APP_KEY:?Set a persistent Laravel APP_KEY in the deployment environment}"
: "${APP_URL:?Set APP_URL to the real publisher HTTPS URL}"
for dir in storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
  install -d -o www-data -g www-data -m 0750 "$dir"
done
# Deliberately opt-in; no seeding or destructive schema operations at startup.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  runuser -u www-data -- php artisan migrate --force --no-interaction
fi
case "${NEWS_AI_WORKERS:-1}" in 1|2|3|4) ;; *) echo 'NEWS_AI_WORKERS must be 1–4' >&2; exit 1;; esac
export NEWS_AI_WORKERS="${NEWS_AI_WORKERS:-1}"
exec /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf
