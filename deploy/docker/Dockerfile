# syntax=docker/dockerfile:1.7

FROM php:8.4-apache AS base

ARG APP_ENV=prod

ENV APP_ENV=${APP_ENV} \
    APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        curl \
        unzip \
        libicu-dev \
        libonig-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        gd \
        intl \
        mbstring \
        pdo_mysql \
        zip \
        opcache \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.8 /usr/bin/composer /usr/local/bin/composer

RUN sed -ri \
    -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf \
    /etc/apache2/apache2.conf \
    /etc/apache2/conf-available/*.conf

WORKDIR /var/www/html

COPY deploy/docker/php.ini \
    /usr/local/etc/php/conf.d/99-prica.ini


# CI-only runtime; neither development nor production inherits Xdebug.
FROM base AS integration-coverage

RUN pecl install xdebug-3.5.3 \
    && docker-php-ext-enable xdebug

FROM base AS development

ENV APP_ENV=dev

COPY composer.json composer.lock* ./

RUN if [ -f composer.lock ]; then \
        composer install \
            --prefer-dist \
            --no-interaction \
            --no-progress \
            --no-scripts; \
    else \
        composer update \
            --prefer-dist \
            --no-interaction \
            --no-progress \
            --no-scripts; \
    fi

COPY . .

RUN composer dump-autoload \
        --optimize \
        --no-interaction \
    && mkdir -p \
        var/cache \
        var/log \
        var/storage \
    && chown -R www-data:www-data var

EXPOSE 80

CMD ["apache2-foreground"]


FROM base AS production

ENV APP_ENV=prod

COPY composer.json composer.lock ./

RUN composer install \
        --no-dev \
        --prefer-dist \
        --no-interaction \
        --no-progress \
        --no-scripts \
        --classmap-authoritative

COPY . .

RUN composer dump-autoload \
        --no-dev \
        --classmap-authoritative \
        --no-interaction \
    && mkdir -p \
        var/cache \
        var/log \
        var/storage \
    && chown -R www-data:www-data var

EXPOSE 80

CMD ["apache2-foreground"]
