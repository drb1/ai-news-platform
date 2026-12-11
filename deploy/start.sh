#!/bin/sh
set -eu
cd /var/www/html
: "${APP_KEY:?Set a persistent Laravel APP_KEY in the deployment environment}"
: "${APP_URL:?Set APP_URL to the real publisher HTTPS URL}"
for dir in storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
  install -d -o www-data -g www-data -m 0750 "$dir"
done
# Repair only disposable thumbnail cache left by earlier root CLI diagnostics.
preview_dir=storage/app/private/admin-preview-cache
install -d -o www-data -g www-data -m 0750 "$preview_dir"
find "$preview_dir" -type d -exec chown www-data:www-data {} + -exec chmod 0750 {} +
find "$preview_dir" -type f -exec chown www-data:www-data {} + -exec chmod 0640 {} +
# Deliberately opt-in; no seeding or destructive schema operations at startup.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  runuser -u www-data -- php artisan migrate --force --no-interaction
fi
# Generate release-local caches only at runtime, after Dokploy injects the
# deployment environment. Never bake credentials into a Docker image.
case "${LARAVEL_PRODUCTION_CACHE:-false}" in
  true)
    echo "Preparing Laravel configuration, route and Blade caches."
    (
      umask 077
      runuser -u www-data -- php artisan config:cache --no-interaction
      # runuser/PAM may reset the inherited umask. Protect cached credentials explicitly.
      chmod 0600 bootstrap/cache/config.php
      runuser -u www-data -- php artisan route:cache --no-interaction
      runuser -u www-data -- php artisan view:cache --no-interaction
    )
    ;;
  false) ;;
  *) echo "LARAVEL_PRODUCTION_CACHE must be true or false." >&2; exit 1 ;;
esac
/var/www/html/deploy/runtime-tuning.sh
exec /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf
