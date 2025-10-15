FROM composer:2 AS builder

COPY composer.* .

RUN composer install --ignore-platform-reqs

FROM php:8.4-apache

RUN apt-get update && apt-get -y install locales && locale-gen de_DE de_DE.utf8 \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY php.ini $PHP_INI_DIR/conf.d/custom.ini
RUN curl -sSLf \
        -o /usr/local/bin/install-php-extensions \
        https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions && \
    chmod +x /usr/local/bin/install-php-extensions && \
    install-php-extensions \
        gd \
        mysqli \
        opcache

COPY --from=builder /app/vendor /var/www/vendor
COPY templates /var/www/templates
COPY web /var/www/html

RUN chown -R www-data: /var/www
