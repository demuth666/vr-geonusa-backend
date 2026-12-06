# syntax=docker/dockerfile:1.7

FROM dunglas/frankenphp:1.8.0-php8.4-alpine AS php_base

RUN install-php-extensions \
    intl \
    opcache \
    pcntl \
    pdo_pgsql \
    redis \
    zip

FROM php_base AS vendor

COPY --from=composer:2.10.2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY apps/api/composer.json apps/api/composer.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --no-scripts

COPY apps/api/ ./
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && rm -rf tests phpunit.xml .env .env.example .editorconfig

FROM php_base AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false \
    SERVER_NAME=:8000 \
    XDG_CONFIG_HOME=/config \
    XDG_DATA_HOME=/data

COPY infrastructure/docker/php-upload.ini /usr/local/etc/php/conf.d/98-uploads.ini
COPY infrastructure/docker/php-prod.ini /usr/local/etc/php/conf.d/99-production.ini
COPY infrastructure/docker/Caddyfile /etc/caddy/Caddyfile
COPY infrastructure/docker/api-entrypoint.sh /usr/local/bin/api-entrypoint.sh
RUN chmod +x /usr/local/bin/api-entrypoint.sh

WORKDIR /app

COPY --from=vendor --chown=www-data:www-data /app /app

RUN mkdir -p \
        /config/caddy \
        /data/caddy \
        /app/storage/app/private \
        /app/storage/app/public \
        /app/storage/framework/cache/data \
        /app/storage/framework/sessions \
        /app/storage/framework/views \
        /app/storage/logs \
        /app/bootstrap/cache \
    && ln -sfn /app/storage/app/public /app/public/storage \
    && chown -R www-data:www-data /config /data /app/storage /app/bootstrap/cache

USER www-data

EXPOSE 8000

HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=5 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1:8000/health') === false ? 1 : 0);"

ENTRYPOINT ["/usr/local/bin/api-entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
