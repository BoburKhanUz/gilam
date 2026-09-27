# PHP-FPM image for the Carpet Platform backend.
# Standard, proxy/CA-agnostic build — no assumptions about the host network.
# Keep in sync with config.platform.php in backend/composer.json, so
# dependencies are always resolved for the PHP version that actually runs.
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-fpm-alpine

RUN apk add --no-cache \
        bash \
        curl \
        git \
        icu-dev \
        libzip-dev \
        oniguruma-dev \
        postgresql-dev \
        freetype-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        pcntl \
        bcmath \
        intl \
        zip \
        gd \
        opcache \
        exif \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && curl -fsSL https://pecl.php.net/get/redis-6.3.0.tgz -o /tmp/redis.tgz \
    && mkdir -p /tmp/redis \
    && tar xzf /tmp/redis.tgz -C /tmp/redis --strip-components=1 \
    && ( cd /tmp/redis && phpize && ./configure && make -j"$(nproc)" && make install ) \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/redis /tmp/redis.tgz \
    && apk del .build-deps

# Composer, pinned via the official image rather than a curl|bash install.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Match the host user's uid/gid so the bind-mounted backend/storage and
# backend/bootstrap/cache stay writable in development (set HOST_UID/HOST_GID
# in the root .env).
ARG HOST_UID=1000
ARG HOST_GID=1000
RUN addgroup -g "${HOST_GID}" www && adduser -G www -u "${HOST_UID}" -D -h /var/www/html www

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-carpet-platform.ini

USER www

EXPOSE 9000

CMD ["php-fpm"]
