# The production image for the Raspberry Pi (and any other machine): build from the repo root with
#   docker build -f deploy/Dockerfile .
# Written for Docker 20.10 (the Pi's version): no newer-only syntax, no BuildKit-only features.

# --- base: the pinned PHP + nginx + FPM image, plus the PHP extensions this app needs (it uses the GD image driver).
# Pinned to one exact version so it only changes when this line changes.
FROM serversideup/php:8.3-fpm-nginx-v5.2.9 AS base
USER root
RUN install-php-extensions gd bcmath intl exif
USER www-data
WORKDIR /var/www/html

# --- vendor: the PHP packages without the dev tools (cached until composer.json or composer.lock changes).
FROM base AS vendor
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# --- assets: the browser files (Vite). Tailwind also scans a few Blade files inside vendor/, so vendor comes along.
FROM node:20-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
COPY public ./public
COPY --from=vendor /var/www/html/vendor ./vendor
RUN npm run build

# --- app: what actually runs.
FROM base AS app
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
# The key here is a placeholder for the build only; the real key comes from the .env on the machine at run time.
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= php artisan package:discover --ansi
# The folders Laravel writes to (the ignore file strips the build machine's own storage); the data volume starts from these.
RUN mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
