# syntax=docker/dockerfile:1.7

# Stage 1: Composer dependencies
FROM composer:2.8 AS vendor
WORKDIR /app
COPY src/composer.json src/composer.lock ./
# ext-intl chỉ thiếu ở image composer; stage "app" bên dưới có cài intl.
RUN composer install \
    --ignore-platform-req=ext-intl \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

# Stage 2: Production PHP 8.4-FPM runtime
FROM php:8.4-fpm-alpine AS app

RUN apk add --no-cache \
    bash \
    curl \
    icu-dev \
    libpq-dev \
    libzip-dev \
    sqlite-dev \
    tzdata \
    $PHPIZE_DEPS \
    && docker-php-ext-install -j$(nproc) \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        pdo_sqlite \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

ENV TZ=Asia/Ho_Chi_Minh

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-stockforest.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/php/zz-fpm-lowmem.conf /usr/local/etc/php-fpm.d/zz-lowmem.conf
COPY docker/entrypoint.sh /usr/local/bin/sf-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/sf-entrypoint && chmod +x /usr/local/bin/sf-entrypoint

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY src/ .

RUN mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache public/css public/js public/fonts \
    && chown -R www-data:www-data storage bootstrap/cache public/css public/js public/fonts \
    && chmod -R 775 storage bootstrap/cache

USER www-data

RUN php artisan package:discover --ansi || true

# CSS/JS/font của Filament không có trong git (src/.gitignore) và composer chạy --no-scripts, nên phải xuất ở đây.
# nginx phục vụ thư mục src/public trên VPS: bước deploy chép chúng ra bằng scripts/chep-tai-nguyen-filament.sh.
RUN php artisan filament:assets --no-interaction \
    && test -f public/js/filament/filament/app.js \
    && test -f public/css/filament/filament/app.css \
    && test -f public/fonts/filament/filament/inter/index.css

EXPOSE 9000

HEALTHCHECK --interval=15s --timeout=5s --start-period=15s --retries=3 \
    CMD php-fpm -t || exit 1

ENTRYPOINT ["sf-entrypoint"]
CMD ["php-fpm"]
