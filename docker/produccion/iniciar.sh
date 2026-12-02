#!/bin/sh
# Arranque de los contenedores de producción de Hyper MiniMarket.
#   web     FrankenPHP en HTTP :8000; el proxy del VPS (Nginx/Caddy) pone el HTTPS.
#   cola    trabajos en segundo plano (correos, pedidos, comprobantes).
#   tareas  programador: expira pedidos online sin confirmar, suscripciones, padrón de SUNAT de cada noche.
#   otro    cualquier comando, p. ej. `php artisan migrate --force`.
set -e
cd /app

php artisan optimize > /dev/null

case "${1:-web}" in
  web)
    exec frankenphp php-server --root /app/public --listen 0.0.0.0:8000
    ;;
  cola)
    exec php artisan queue:work redis --queue=sunat,mail,marketplace,default \
        --sleep=1 --tries=3 --backoff=5,30,120 --timeout=60 --max-jobs=500 --max-time=3600 --memory=256
    ;;
  tareas)
    exec php artisan schedule:work
    ;;
  *)
    exec "$@"
    ;;
esac
