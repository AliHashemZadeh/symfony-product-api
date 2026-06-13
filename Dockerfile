#FROM ubuntu:latest
#LABEL authors="ali"
#
#ENTRYPOINT ["top", "-b"]
FROM php:8.5-cli

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libzip-dev \
    && docker-php-ext-install pdo pdo_mysql zip \
    && apt-get clean

#COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

#COPY composer.json composer.lock ./

#RUN composer install \
#    --prefer-dist \
#    --no-dev \
#    --optimize-autoloader \
#    --no-interaction \
#    --no-progress

COPY . .

EXPOSE 8000

CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
