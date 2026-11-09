# PHP image for the Laravel API.
#   dev  - used by docker-compose.yml (code is mounted, runs artisan serve)
#   prod - used by docker-compose.prod.yml (code baked in, runs php-fpm)

FROM php:8.4-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pdo_sqlite intl zip bcmath pcntl exif gd opcache
# pg_dump + age: encrypted database backups (php artisan backup:database)
RUN apk add --no-cache postgresql17-client age

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php-common.ini /usr/local/etc/php/conf.d/zz-common.ini

WORKDIR /var/www/api

# ---------------------------------------------------------------------------
FROM base AS dev

ARG UID=1000
ARG GID=1000
RUN addgroup -g ${GID} app 2>/dev/null || true \
 && adduser -D -u ${UID} -G $(getent group ${GID} | cut -d: -f1) app 2>/dev/null || true
USER ${UID}:${GID}

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

# ---------------------------------------------------------------------------
FROM base AS prod

COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini

COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY api/ ./
RUN composer dump-autoload --optimize --no-dev \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

USER www-data
ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]
