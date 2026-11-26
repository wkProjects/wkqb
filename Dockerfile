FROM composer:2 AS builder

WORKDIR /app

# Dependencies first (cached as long as composer.json/lock don't change)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-scripts --ignore-platform-reqs

# Then the application classes, so the optimized autoloader includes them
COPY src ./src
RUN composer dump-autoload --no-dev --optimize

FROM ghcr.io/wkprojects/docker-php-runtime:main

# Everything except web/ stays outside the document root (/var/www/html)
COPY --from=builder /app/vendor /var/www/vendor
COPY src /var/www/src
COPY bootstrap.php /var/www/bootstrap.php
COPY config /var/www/config
COPY bin /var/www/bin
COPY templates /var/www/templates
COPY web /var/www/html

RUN chown -R www-data: /var/www
