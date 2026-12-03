#!/usr/bin/env bash
# Despliegue de Hyper MiniMarket (primera vez y cada actualización). Desde la carpeta del proyecto en el VPS:
#   git pull && bash scripts/produccion/desplegar.sh
# Construye la imagen, migra como dueño del esquema (mini_owner), levanta app/cola/tareas y comprueba /up.
# Si la app nueva no responde, vuelve a la imagen anterior.
set -euo pipefail
cd "$(dirname "$0")/../.."

[ -f .env.produccion ] || { echo "Falta .env.produccion (bash scripts/produccion/instalar-vps.sh lo crea)."; exit 1; }
valor() { { grep -E "^$1=" .env.produccion || true; } | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

DOMINIO="$(valor DOMINIO)"
PUERTO="$(valor PUERTO_APP)"; PUERTO="${PUERTO:-8095}"
for clave in DOMINIO APP_KEY POSTGRES_SUPERUSER_PASSWORD DB_PASSWORD DB_OWNER_PASSWORD DB_PLATFORM_PASSWORD; do
    [ -n "$(valor "$clave")" ] || { echo "Falta $clave en .env.produccion."; exit 1; }
done

# Modo tienda (scripts/tienda/instalar.sh): COMPOSE_EXTRA=compose.tienda.yml y SERVICIOS_EXTRA=caddy.
COMPOSE_EXTRA="$(valor COMPOSE_EXTRA)"
SERVICIOS_EXTRA="$(valor SERVICIOS_EXTRA)"
URL_PUBLICA="$(valor URL_TIENDA)"; URL_PUBLICA="${URL_PUBLICA:-https://${DOMINIO}}"
dc() { docker compose -f compose.prod.yml ${COMPOSE_EXTRA:+-f "$COMPOSE_EXTRA"} --env-file .env.produccion "$@"; }
# -T: sin terminal interactiva (también funciona desde Git Bash en Windows).
como_owner() { dc run --rm -T --no-deps -e DB_USERNAME=mini_owner -e "DB_PASSWORD=$(valor DB_OWNER_PASSWORD)" app "$@"; }

echo "▸ Commit: $(git rev-parse --short HEAD 2>/dev/null || echo '?') ($(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo '?'))"

if docker image inspect minimarket:latest > /dev/null 2>&1; then
    docker tag minimarket:latest minimarket:anterior
fi

echo "▸ Construyendo la imagen…"
dc build app

echo "▸ Base de datos y Redis…"
dc up -d --wait postgres redis redis-cache

echo "▸ Migraciones y datos base (roles, permisos, planes) como dueño del esquema…"
como_owner php artisan migrate --force
como_owner php artisan db:seed --force

echo "▸ App, cola y tareas…"
# shellcheck disable=SC2086 # SERVICIOS_EXTRA es una lista separada por espacios
dc up -d --remove-orphans app cola tareas $SERVICIOS_EXTRA

echo "▸ Comprobando salud en http://127.0.0.1:${PUERTO}/up …"
for _ in $(seq 1 30); do
    if curl -fsS -o /dev/null "http://127.0.0.1:${PUERTO}/up"; then
        dc ps
        echo "✔ Listo: ${URL_PUBLICA}"
        [ -n "$COMPOSE_EXTRA" ] || echo "  Panel: https://admin.${DOMINIO}"
        exit 0
    fi
    sleep 2
done

echo "✘ La app nueva no responde. Últimos registros:"
dc logs --tail=60 app || true
if docker image inspect minimarket:anterior > /dev/null 2>&1; then
    echo "▸ Volviendo a la imagen anterior (las migraciones ya aplicadas no se deshacen)…"
    docker tag minimarket:anterior minimarket:latest
    # shellcheck disable=SC2086
    dc up -d --no-build app cola tareas $SERVICIOS_EXTRA
fi
exit 1
