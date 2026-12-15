ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli

ARG EXTRA_EXTENSIONS=""

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions mbstring zip ${EXTRA_EXTENSIONS}

ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
