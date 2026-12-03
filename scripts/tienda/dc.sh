#!/usr/bin/env bash
# docker compose del modo tienda. Ejemplos:
#   bash scripts/tienda/dc.sh ps
#   bash scripts/tienda/dc.sh logs -f app
#   bash scripts/tienda/dc.sh exec app php artisan tenants:create-owner tienda otro@correo.pe
cd "$(dirname "$0")/../.." || exit 1
export MSYS_NO_PATHCONV=1
exec docker compose -f compose.prod.yml -f compose.tienda.yml --env-file .env.produccion "$@"
