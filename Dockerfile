FROM composer:2 AS composer

FROM php:8.4-fpm AS base
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev \
    && docker-php-ext-install pdo pdo_mysql zip intl opcache pcntl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /app

FROM base AS dev
COPY . .
RUN composer install --prefer-dist --no-interaction --no-progress
EXPOSE 9000
CMD ["php-fpm"]

FROM base AS prod
ENV APP_ENV=prod
COPY . .
RUN composer install --prefer-dist --no-interaction --no-progress --no-dev --optimize-autoloader
EXPOSE 9000
CMD ["php-fpm"]
