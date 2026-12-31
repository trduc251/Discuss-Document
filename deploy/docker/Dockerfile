# syntax=docker/dockerfile:1.7
# Production container image for ERP.Core + Discuss + Documents + offline Python AI
FROM php:8.4-fpm-alpine AS app-base

ARG APP_UID=1000
ARG APP_GID=1000

RUN apk add --no-cache \
    bash \
    ca-certificates \
    curl \
    freetype-dev \
    icu-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libpq-dev \
    libxml2-dev \
    libzip-dev \
    oniguruma-dev \
    python3 \
    py3-pip \
    sqlite-dev \
    unzip \
    zip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        pdo_sqlite \
        xml \
        zip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

# Non-root application user
RUN addgroup -g "${APP_GID}" erp && adduser -u "${APP_UID}" -G erp -s /bin/sh -D erp

WORKDIR /var/www/html

COPY deploy/docker/php/php.ini /usr/local/etc/php/conf.d/99-erp.ini
COPY deploy/docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini

# Copy application source (mount/sync ERP.Core runtime at build or deploy stage)
COPY --chown=erp:erp Modules/ ./Modules/
COPY --chown=erp:erp AI/ ./AI/

# Ensure Python offline AI directories remain readable without external network access
RUN mkdir -p storage/app/private storage/logs bootstrap/cache \
    && chown -R erp:erp storage bootstrap/cache

USER erp

EXPOSE 9000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php-fpm -t || exit 1

CMD ["php-fpm", "-F"]
