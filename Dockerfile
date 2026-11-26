FROM composer:2 AS builder

COPY composer.* .

RUN composer install --no-dev --ignore-platform-reqs

FROM ghcr.io/wkprojects/docker-php-runtime:main

COPY --from=builder /app/vendor /var/www/vendor
COPY bootstrap.php /var/www/bootstrap.php
COPY bin /var/www/bin
COPY config /var/www/config
COPY src /var/www/src
COPY templates /var/www/templates
COPY web /var/www/html

RUN chown -R www-data: /var/www
