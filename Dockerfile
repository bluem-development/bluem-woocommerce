# Developer image for running Composer on the plugin's minimum PHP branch.
FROM php:8.4.28-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git zip unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www
