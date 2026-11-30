# syntax=docker/dockerfile:1.7
# Zylvexa backend (Laravel 13 + Filament) — Nginx + PHP-FPM in one container.

FROM serversideup/php:8.5-fpm-nginx-alpine AS base
USER root
RUN install-php-extensions intl bcmath
WORKDIR /var/www/html

# ---- Dependencies (production) ----
FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

# ---- Test image: dev dependencies, used by CI and local runs ----
FROM base AS test
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize
USER www-data
CMD ["php", "artisan", "test", "--compact"]

# ---- Production runtime ----
FROM base AS production
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_STORAGE_LINK=false \
    SSL_MODE=off
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && rm -rf tests .env .env.* node_modules \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data
