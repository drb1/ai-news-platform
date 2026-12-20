FROM node:22-bookworm-slim AS frontend
WORKDIR /build
COPY package*.json ./
RUN if [ -f package-lock.json ]; then npm ci; else npm install; fi
COPY resources ./resources
COPY public/css ./public/css
COPY public/js ./public/js
RUN npm run build

FROM php:8.5-apache-bookworm
WORKDIR /var/www/html
RUN apt-get update && apt-get install -y --no-install-recommends \
    supervisor git unzip curl imagemagick gifsicle webp ffmpeg util-linux libpq-dev libsqlite3-dev libonig-dev libicu-dev libzip-dev \
    libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pdo_mysql intl zip bcmath pcntl gd \
 && if ! php -m | grep -qi '^pdo_sqlite$'; then docker-php-ext-install pdo_sqlite; fi \
 && pecl install redis-6.3.0 && docker-php-ext-enable redis \
 && rm -rf /tmp/pear /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
COPY --from=frontend /build/public/build ./public/build
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/http-compression.conf /etc/apache2/conf-available/news-http-compression.conf
COPY deploy/runtime-diagnostics.conf /etc/apache2/conf-available/news-runtime-diagnostics.conf
COPY deploy/supervisord.conf /etc/supervisor/conf.d/news.conf
COPY deploy/php.ini /usr/local/etc/php/conf.d/news.ini
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && a2enmod rewrite headers \
 && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod +x deploy/start.sh deploy/background.sh deploy/runtime-tuning.sh deploy/runtime-report.sh
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=90s CMD curl -fsS http://127.0.0.1/up || exit 1
ENTRYPOINT ["/var/www/html/deploy/start.sh"]
