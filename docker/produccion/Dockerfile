# Imagen de producción de Hyper MiniMarket: FrankenPHP (PHP 8.4). La misma imagen corre la web, la cola
# y las tareas programadas (ver iniciar.sh). Detrás del proxy del VPS escucha HTTP en :8000.
#   docker build -f docker/produccion/Dockerfile -t minimarket:latest .

FROM dunglas/frankenphp:1-php8.4-bookworm AS base
RUN install-php-extensions pdo_pgsql pgsql redis zip intl gmp bcmath pcntl gd exif opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client procps \
    && rm -rf /var/lib/apt/lists/*
COPY docker/produccion/php.ini $PHP_INI_DIR/conf.d/zz-minimarket.ini
WORKDIR /app

# Construcción: Composer sin dependencias de desarrollo y assets de Vite. El plugin de Wayfinder ejecuta
# `php artisan wayfinder:generate` durante el build, por eso esta etapa tiene PHP y Node a la vez.
FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
# Variables temporales solo para arrancar Laravel durante el build (Wayfinder): no quedan en la imagen. Sin
# .env, Laravel asumiría producción y sus comprobaciones de arranque exigirían la configuración real.
RUN export APP_ENV=build APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        SESSION_DRIVER=array CACHE_STORE=array QUEUE_CONNECTION=sync \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan wayfinder:generate --with-form \
    && npm run build \
    && rm -rf node_modules public/hot resources/js/actions resources/js/routes resources/js/wayfinder \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
        storage/app/public storage/app/private bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage

FROM base AS app
COPY --from=build /app /app
COPY docker/produccion/iniciar.sh /usr/local/bin/iniciar
# Procesos sin root: el usuario www-data es dueño solo de lo que la app escribe.
RUN chmod +x /usr/local/bin/iniciar \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache
ENV XDG_CONFIG_HOME=/tmp/config XDG_DATA_HOME=/tmp/data
USER www-data
# La imagen base trae un healthcheck de Caddy (puerto 2019); aquí se comprueba /up desde compose.
HEALTHCHECK NONE
ENTRYPOINT ["iniciar"]
CMD ["web"]
