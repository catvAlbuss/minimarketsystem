#!/usr/bin/env bash
# Certificado HTTPS (Let's Encrypt, desafío HTTP-01) para el dominio base, admin, negocios y CADA minimarket,
# y sitio completo de Nginx. Sirve con cualquier proveedor de DNS (Hostinger incluido), sin comodín.
# Se puede ejecutar cuantas veces quieras: si no hay minimarkets nuevos, certbot no hace nada.
#
#   sudo bash scripts/produccion/certificado.sh correo@gespro.io
#
# Para que cada minimarket nuevo (registro en negocios.DOMINIO o tenants:create) tenga HTTPS solo, agrega
# en el crontab de root (sudo crontab -e):
#   */10 * * * *  bash /var/www/minimarket/scripts/produccion/certificado.sh >> /var/log/minimarket-certificado.log 2>&1
set -euo pipefail
cd "$(dirname "$0")/../.."
[ "$(id -u)" = 0 ] || exec sudo bash "$0" "$@"

valor() { grep -E "^$1=" .env.produccion | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DOMINIO="$(valor DOMINIO)"
PUERTO="$(valor PUERTO_APP)"; PUERTO="${PUERTO:-8095}"
CORREO="${1:-${CERTBOT_EMAIL:-}}"
WEBROOT=/var/www/html
SITIO=/etc/nginx/sites-available/minimarket

export PATH="/usr/local/sbin:/usr/sbin:/sbin:$PATH"
command -v certbot > /dev/null || { apt-get update -qq && apt-get install -y -qq certbot; }
mkdir -p "$WEBROOT/.well-known/acme-challenge"

# Sin certificado todavía: primero solo el bloque del puerto 80 (sirve el desafío de Let's Encrypt). El
# bloque 443 sin certificado rompería `nginx -t` para todos los sitios del VPS.
if [ ! -f "/etc/letsencrypt/live/${DOMINIO}/fullchain.pem" ]; then
    sed -e "s|__DOMINIO__|${DOMINIO}|g" -e "s|__PUERTO__|${PUERTO}|g" docker/produccion/nginx.conf.example \
        | awk '{ print } /^}$/ { exit }' > "$SITIO"
    ln -sfn "$SITIO" /etc/nginx/sites-enabled/minimarket
    if nginx -t; then
        systemctl reload nginx
    else
        rm -f /etc/nginx/sites-enabled/minimarket
        echo "✘ nginx -t falló con el bloque HTTP; se quitó el sitio."; exit 1
    fi
fi

# Nombres: dominio base, servicios y un subdominio por minimarket activo (máximo 100 por certificado).
mapfile -t SLUGS < <(docker compose -f compose.prod.yml --env-file .env.produccion exec -T postgres \
    psql -U postgres -d minimarket -Atc "SELECT slug FROM tenants ORDER BY id")
NOMBRES=("$DOMINIO" "admin.$DOMINIO" "negocios.$DOMINIO")
for slug in "${SLUGS[@]}"; do
    [ -n "$slug" ] && NOMBRES+=("$slug.$DOMINIO")
done
if [ "${#NOMBRES[@]}" -gt 100 ]; then
    echo "✘ Más de 100 subdominios: pasa a un certificado comodín (docs/15-despliegue-vps.md, paso 5)."; exit 1
fi

ARGS=()
for nombre in "${NOMBRES[@]}"; do ARGS+=(-d "$nombre"); done
if [ -n "$CORREO" ]; then ARGS+=(-m "$CORREO"); else ARGS+=(--register-unsafely-without-email); fi

certbot certonly --webroot -w "$WEBROOT" --cert-name "$DOMINIO" --expand --keep-until-expiring \
    --non-interactive --agree-tos --deploy-hook "systemctl reload nginx" "${ARGS[@]}"

# Sitio completo (HTTP → HTTPS y proxy a la app). Si nginx -t falla, se deja el anterior.
NUEVO="$(mktemp)"
sed -e "s|__DOMINIO__|${DOMINIO}|g" -e "s|__PUERTO__|${PUERTO}|g" docker/produccion/nginx.conf.example > "$NUEVO"
if ! cmp -s "$NUEVO" "$SITIO"; then
    [ -f "$SITIO" ] && cp "$SITIO" "$SITIO.anterior"
    cp "$NUEVO" "$SITIO"
    ln -sfn "$SITIO" /etc/nginx/sites-enabled/minimarket
    if nginx -t; then
        systemctl reload nginx
    else
        [ -f "$SITIO.anterior" ] && cp "$SITIO.anterior" "$SITIO" || rm -f /etc/nginx/sites-enabled/minimarket
        echo "✘ nginx -t falló; se restauró el sitio anterior."; exit 1
    fi
fi
rm -f "$NUEVO"
echo "✔ $(date '+%F %T') HTTPS para ${#NOMBRES[@]} nombres: ${NOMBRES[*]}"
