# syntax=docker/dockerfile:1
# One image serves the API and the built frontend. Build context: the repository root.
# Sized for a 512 MB host (Render free tier): no dev dependencies, a small Apache worker pool, OPcache on.

# ---- 1. Frontend build -------------------------------------------------------------------------------------------
FROM node:22-alpine AS frontend
WORKDIR /frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build

# ---- 2. PHP dependencies -----------------------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
# The runtime image has the PHP extensions; this stage only downloads packages, so platform checks are skipped here.
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY backend/ ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --optimize-autoloader --classmap-authoritative --prefer-dist --ignore-platform-reqs \
    && rm -rf tests .env .env.* storage/logs/* storage/framework/*/* public/storage public/hot

# ---- 3. Runtime --------------------------------------------------------------------------------------------------
FROM php:8.4-apache AS runtime

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip bcmath opcache pcntl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Apache: serve backend/public, keep the worker pool small, and hide version banners.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri "s#/var/www/html#\${APACHE_DOCUMENT_ROOT}#g" /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '%s\n' \
        'ServerTokens Prod' 'ServerSignature Off' 'TraceEnable Off' \
        '<Directory ${APACHE_DOCUMENT_ROOT}>' '    AllowOverride All' '    Require all granted' '</Directory>' \
        > /etc/apache2/conf-available/nasaq.conf \
    && a2enconf nasaq \
    && printf '%s\n' \
        '<IfModule mpm_prefork_module>' \
        '    StartServers 2' '    MinSpareServers 1' '    MaxSpareServers 3' \
        '    MaxRequestWorkers 8' '    MaxConnectionsPerChild 500' \
        '</IfModule>' > /etc/apache2/conf-available/nasaq-mpm.conf \
    && a2enconf nasaq-mpm

RUN { \
        echo 'memory_limit=160M'; \
        echo 'expose_php=0'; \
        echo 'upload_max_filesize=25M'; \
        echo 'post_max_size=30M'; \
        echo 'opcache.enable=1'; \
        echo 'opcache.memory_consumption=64'; \
        echo 'opcache.interned_strings_buffer=8'; \
        echo 'opcache.max_accelerated_files=10000'; \
        echo 'opcache.validate_timestamps=0'; \
    } > /usr/local/etc/php/conf.d/nasaq.ini

WORKDIR /var/www/html
COPY --from=vendor /app/ ./

# The built frontend sits beside index.php: assets are served by Apache, every other page address by the SPA fallback.
COPY --from=frontend /frontend/dist/assets ./public/assets
COPY --from=frontend /frontend/dist/favicon.png ./public/favicon.png
COPY --from=frontend /frontend/dist/index.html ./public/spa.html

RUN mkdir -p resources/views storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh && chmod +x /usr/local/bin/docker-entrypoint.sh

ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PORT=10000
EXPOSE 10000
ENTRYPOINT ["docker-entrypoint.sh"]
