# LUNET on Render (or any Docker host): Apache + PHP 8.4, document root public/.
FROM composer:2 AS composer

FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev unzip \
 && docker-php-ext-install intl opcache \
 && a2enmod expires \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer

# Render sends traffic to $PORT (10000 by default).
ENV APP_ENV=prod APP_DEBUG=0 PORT=10000
WORKDIR /app

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative \
 && php bin/console cache:clear \
 && php bin/console assets:install public \
 && php -r 'require "vendor/autoload.php"; new App\Service\Catalog("/app");' \
 && cat public/styles.css public/atelier.css public/finish.css public/gallery.css > public/site.css \
 && chown -R www-data:www-data var data

COPY docker/php.ini /usr/local/etc/php/conf.d/lunet.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
RUN echo 'Listen ${PORT}' > /etc/apache2/ports.conf
