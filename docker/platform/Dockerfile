# syntax=docker/dockerfile:1.7@sha256:a57df69d0ea827fb7266491f2813635de6f17269be881f696fbfdf2d83dda33e

FROM node:24.14.0-bookworm-slim@sha256:d8e448a56fc63242f70026718378bd4b00f8c82e78d20eefb199224a4d8e33d8 AS assets
WORKDIR /build
COPY apps/platform/package.json apps/platform/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY apps/platform/resources ./resources
COPY apps/platform/tsconfig.json apps/platform/vite.config.ts ./
RUN npm run build

FROM composer:2.10.2@sha256:5946476338742b200bb9ff88f8be56275ddae4b3949c72305cb0dbf10cfcb760 AS composer

FROM dunglas/frankenphp:1.12.6-php8.5-bookworm@sha256:ee60c45ee50f3d712e5fcb51ca74fc9cb1bad1be0402c147912e70aeec7c5aa7 AS php-base
RUN set -eux; \
    install-php-extensions \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        zip; \
    attempt=1; \
    while :; do \
        if install-php-extensions redis-6.3.0; then \
            break; \
        fi; \
        if [ "$attempt" -ge 3 ]; then \
            echo "Redis PHP extension installation failed after ${attempt} attempts" >&2; \
            exit 1; \
        fi; \
        rm -rf /tmp/pear/download /tmp/pear/cache; \
        sleep "$((attempt * 2))"; \
        attempt="$((attempt + 1))"; \
    done; \
    php -m | grep -qx redis
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app

FROM php-base AS dependencies
COPY apps/platform/composer.json apps/platform/composer.lock ./
RUN composer install \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts

FROM php-base AS development
RUN printf 'memory_limit=1G\n' > /usr/local/etc/php/conf.d/99-school-test-memory.ini \
    && php -r 'if (ini_get("memory_limit") !== "1G") { fwrite(STDERR, "PHP test memory limit was not applied\\n"); exit(1); }'
# Rendered Digital ID acceptance tools (PDF rasterise, QR decode, image compare).
RUN apt-get update && apt-get install -y --no-install-recommends poppler-utils zbar-tools imagemagick librsvg2-bin \
    && command -v pdftoppm \
    && command -v rsvg-convert \
    && command -v identify \
    && command -v compare \
    && command -v zbarimg \
    && rm -rf /var/lib/apt/lists/*
COPY apps/platform ./
COPY scripts /scripts
COPY scripts/acceptance ./scripts/acceptance
COPY --from=dependencies /app/vendor ./vendor
COPY --from=assets /build/public/build ./public/build
RUN test -f .env || cp .env.example .env
RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

FROM php-base AS production
ENV APP_ENV=production
COPY apps/platform ./
COPY docker/platform/Caddyfile /etc/caddy/Caddyfile
COPY --from=assets /build/public/build ./public/build
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data bootstrap/cache storage
USER www-data
EXPOSE 8000
HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=6 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:".(getenv("PORT") ?: "8000")."/up") === false ? 1 : 0);'
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
