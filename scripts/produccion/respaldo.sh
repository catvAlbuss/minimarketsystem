#!/usr/bin/env bash
# Respaldo de Hyper MiniMarket en ./respaldos/: base de datos (pg_dump formato custom, sin el padrón de
# SUNAT, que se vuelve a descargar) y archivos (logos, fotos, capturas de pago). Conserva los últimos 14.
# Programar a diario en el VPS (crontab -e):
#   0 3 * * *  cd /var/www/minimarket && bash scripts/produccion/respaldo.sh >> respaldos/respaldo.log 2>&1
# Restaurar la base:
#   docker compose -f compose.prod.yml --env-file .env.produccion exec -T postgres \
#       pg_restore -U postgres -d minimarket --clean --if-exists < respaldos/minimarket-FECHA.dump
# Restaurar archivos:
#   docker compose -f compose.prod.yml --env-file .env.produccion exec -T app tar -xzf - -C /app/storage/app \
#       < respaldos/archivos-FECHA.tar.gz
# Copia también .env.produccion (APP_KEY) fuera del VPS: sin ella los tokens cifrados no se recuperan.
set -euo pipefail
cd "$(dirname "$0")/../.."
mkdir -p respaldos
chmod 700 respaldos
FECHA="$(date +%Y%m%d-%H%M)"
dc() { docker compose -f compose.prod.yml --env-file .env.produccion "$@"; }

dc exec -T postgres pg_dump -U postgres -Fc --exclude-table-data=sunat_taxpayers --exclude-table-data=sunat_padron_imports minimarket > "respaldos/minimarket-$FECHA.dump"
dc exec -T app tar -czf - -C /app/storage/app --exclude=./private/sunat . > "respaldos/archivos-$FECHA.tar.gz"

for patron in 'minimarket-*.dump' 'archivos-*.tar.gz'; do
    ls -1t respaldos/$patron 2>/dev/null | tail -n +15 | xargs -r rm --
done
echo "✔ $(date '+%F %T') respaldos/minimarket-$FECHA.dump y respaldos/archivos-$FECHA.tar.gz"
