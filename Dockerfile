FROM node:22-bookworm-slim AS styles
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci
COPY src/ src/
COPY public/ public/
RUN test ! -e public/config.local.php && npm run build

FROM php:8.4-apache-bookworm
ENV PORT=10000
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install -j$(nproc) mysqli pdo_pgsql \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf /var/lib/apt/lists/*
COPY deploy/render/ports.conf /etc/apache2/ports.conf
COPY deploy/render/site.conf /etc/apache2/sites-available/000-default.conf
COPY --from=styles /build/public/ /var/www/html/public/
EXPOSE 10000
