FROM composer:2.8.10 AS composer

FROM php:8.4.27-fpm-bookworm
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql pcntl \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
RUN printf 'upload_max_filesize=25M\npost_max_size=27M\n' > /usr/local/etc/php/conf.d/learning.ini
COPY composer.json composer.lock ./
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --prefer-dist --no-scripts
COPY . .
RUN composer dump-autoload --no-interaction --optimize \
    && mkdir -p storage/app/exports \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
CMD ["php-fpm"]
