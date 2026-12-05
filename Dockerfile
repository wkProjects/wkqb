FROM composer:2 AS builder

WORKDIR /app

# Dependencies first (cached as long as composer.json/lock don't change)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-scripts --ignore-platform-reqs

# Then the application classes, so the optimized autoloader includes them
COPY src ./src
RUN composer dump-autoload --no-dev --optimize

# Front-end packages (package.json): only copied into web/, no bundler. --ignore-scripts: packages run nothing
FROM node:24-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts --no-fund --no-audit && npm run build

# Pinned by digest: after every build of its main branch, docker-php-runtime opens a pull request here with the new one
# (.github/runtime-update.sh there)
FROM ghcr.io/wkprojects/docker-php-runtime:main@sha256:e3b4bd66a0662b1d6bc223369f5f77ac89f1bd40e965e902ae0258a9d74460d6

# Everything except web/ stays outside the document root (/var/www/html). The files stay root's, so the web server
# can't change them (docker-php-runtime makes the document root root's too); it only writes to /tmp (Twig cache,
# sessions)
COPY --from=builder /app/vendor /var/www/vendor
COPY src /var/www/src
COPY bootstrap.php /var/www/bootstrap.php
COPY config /var/www/config
COPY bin /var/www/bin
COPY templates /var/www/templates
COPY web /var/www/html
COPY --from=assets /app/web/js/altcha/vendor /var/www/html/js/altcha/vendor
