FROM composer:2 AS builder

COPY composer.* .

RUN composer install --ignore-platform-reqs

FROM ghcr.io/wkprojects/docker-php-runtime:main

COPY --from=builder /app/vendor /var/www/vendor
COPY templates /var/www/templates
COPY web /var/www/html

RUN chown -R www-data: /var/www
