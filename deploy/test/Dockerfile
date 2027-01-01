# The website with everything it needs, for the test system. Made from the main folder:
#   docker build -f deploy/test/Dockerfile -t bwm .
FROM node:22-bookworm-slim AS pages
ENV CI=1 NODE_OPTIONS=--max-old-space-size=2048
WORKDIR /app
RUN npm install -g pnpm@10.28.0
COPY . .
RUN pnpm install --frozen-lockfile --filter "@bwm/web..." && pnpm --filter @bwm/web build

FROM dunglas/frankenphp:1-php8.4-bookworm
# pg_dump has to be as new as the database.
RUN apt-get update && apt-get install -y --no-install-recommends postgresql-common ca-certificates curl \
    && /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y \
    && apt-get install -y --no-install-recommends postgresql-client-18 \
    && rm -rf /var/lib/apt/lists/*
RUN install-php-extensions pdo_pgsql pgsql redis intl gd exif zip pcntl calendar opcache @composer
COPY deploy/test/php.ini /usr/local/etc/php/conf.d/zz-bwm.ini
WORKDIR /app/apps/web
COPY apps/web/composer.json apps/web/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . /app
COPY --from=pages /app/apps/web/public/build public/build
COPY deploy/test/Caddyfile /etc/caddy/Caddyfile
COPY deploy/test/start.sh /usr/local/bin/bwm-start
RUN mkdir -p storage/app/private storage/app/public storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && chmod +x /usr/local/bin/bwm-start \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy && chown -R www-data:www-data storage bootstrap/cache /data/caddy /config/caddy
# Last, so that a new number does not build everything again.
ARG VERSION=unknown
ENV PLATFORM_VERSION=$VERSION
# The program can write only where it has to.
USER www-data
ENTRYPOINT ["bwm-start"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
