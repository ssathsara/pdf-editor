# syntax=docker/dockerfile:1.7
#
# DocSpace — multi-stage image.
#   target "app": PHP-FPM + queue/scheduler runtime with native PDF tooling
#   target "web": Nginx serving /public (built assets) and proxying to app
#
# The native tools unlock server features the pure-PHP engine cannot do:
#   qpdf (modern PDF parsing, encryption, lossless compression),
#   ghostscript + poppler-utils (rasterizing, thumbnails, lossy compression, redaction),
#   tesseract (OCR), libreoffice (Office ⇄ PDF conversion).

############################
# Frontend assets
############################
FROM node:22-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY vite.config.ts tsconfig.json ./
RUN npx tsc --noEmit && npx vite build

############################
# Composer dependencies
############################
FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-req=ext-*
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

############################
# PHP runtime
############################
FROM php:8.3-fpm-bookworm AS app

ARG WITH_LIBREOFFICE=true

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        qpdf ghostscript poppler-utils \
        tesseract-ocr tesseract-ocr-eng tesseract-ocr-spa tesseract-ocr-fra tesseract-ocr-deu tesseract-ocr-tam tesseract-ocr-sin \
        libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libicu-dev \
        fonts-dejavu-core unzip curl ca-certificates; \
    if [ "$WITH_LIBREOFFICE" = "true" ]; then apt-get install -y --no-install-recommends libreoffice-writer libreoffice-calc libreoffice-impress; fi; \
    docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql gd zip bcmath intl opcache pcntl exif; \
    pecl install redis; docker-php-ext-enable redis; \
    apt-get purge -y --auto-remove libzip-dev libicu-dev; \
    rm -rf /var/lib/apt/lists/* /tmp/pear

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-docspace.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-docspace.conf

WORKDIR /var/www/html
COPY --from=vendor /build /var/www/html
COPY --from=assets /build/public/build /var/www/html/public/build
COPY docker/entrypoint.sh /usr/local/bin/docspace-entrypoint

RUN chmod +x /usr/local/bin/docspace-entrypoint \
    && mkdir -p storage/app/private/docspace storage/app/tmp storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENTRYPOINT ["docspace-entrypoint"]
CMD ["php-fpm"]

############################
# Nginx
############################
FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=vendor /build/public /var/www/html/public
COPY --from=assets /build/public/build /var/www/html/public/build
