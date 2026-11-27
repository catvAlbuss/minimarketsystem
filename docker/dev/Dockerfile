# Entorno de desarrollo de Hyper MiniMarket: PHP 8.4 (FrankenPHP) + Composer + Node 22 en una sola imagen.
# El código se monta como volumen y el contenedor corre con el UID/GID del usuario (ver ./mini),
# así los archivos generados (vendor, node_modules, migraciones) quedan a tu nombre.
# Mismo esquema que ~/hyper/apps/multifarma/docker/dev/Dockerfile.
FROM node:22-bookworm-slim AS node

FROM dunglas/frankenphp:1-php8.4-bookworm

RUN install-php-extensions pdo_pgsql pgsql redis zip intl gmp bcmath pcntl gd exif \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip postgresql-client \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && node --version && npm --version && composer --version

COPY docker/dev/php.ini $PHP_INI_DIR/conf.d/zz-minimarket-dev.ini

# Cachés de Composer y npm en un volumen (se descargan una sola vez por máquina).
ENV HOME=/cache/home \
    XDG_CONFIG_HOME=/cache/home/.config \
    XDG_DATA_HOME=/cache/home/.local/share \
    COMPOSER_HOME=/cache/composer \
    npm_config_cache=/cache/npm \
    npm_config_update_notifier=false \
    DO_NOT_TRACK=1
RUN mkdir -p /cache/home /cache/composer /cache/npm && chmod -R 0777 /cache \
    && git config --system --add safe.directory /app

WORKDIR /app
