#!/usr/bin/env bash
# Instala Hyper MiniMarket en un VPS con Docker, clonando desde GitHub. Se puede volver a ejecutar: si ya
# está clonado, actualiza la rama; si .env.produccion ya existe, lo conserva.
#
#   curl -fsSL https://raw.githubusercontent.com/catvAlbuss/minimarketsystem/emes/scripts/produccion/instalar-vps.sh \
#       | DOMINIO=minimarket.gespro.io bash
#   # o, con el repositorio ya clonado:
#   DOMINIO=minimarket.gespro.io bash scripts/produccion/instalar-vps.sh
#
# Variables (todas opcionales salvo DOMINIO la primera vez):
#   DOMINIO   dominio base: {slug}.DOMINIO, admin.DOMINIO y negocios.DOMINIO
#   DESTINO   carpeta del proyecto              (por defecto /var/www/minimarket)
#   REPO      URL del repositorio               (por defecto https://github.com/catvAlbuss/minimarketsystem.git;
#             si es privado usa la SSH: git@github.com:catvAlbuss/minimarketsystem.git con una deploy key)
#   RAMA      rama a desplegar                  (por defecto emes)
#   PUERTO    puerto local de la app            (por defecto 8095)
#   NGINX     true = instala el sitio de Nginx   (por defecto: true si Nginx está instalado)
#   CERTBOT_EMAIL  correo para avisos de Let's Encrypt
set -euo pipefail

DESTINO="${DESTINO:-/var/www/minimarket}"
REPO="${REPO:-https://github.com/catvAlbuss/minimarketsystem.git}"
RAMA="${RAMA:-emes}"
PUERTO="${PUERTO:-8095}"

paso() { printf '\n\033[1m▸ %s\033[0m\n' "$*"; }
falla() { printf '\033[31m✘ %s\033[0m\n' "$*" >&2; exit 1; }

paso "Requisitos"
command -v git > /dev/null || falla "Instala git: sudo apt install -y git"
command -v docker > /dev/null || falla "Instala Docker: https://docs.docker.com/engine/install/"
docker compose version > /dev/null 2>&1 || falla "Falta el plugin docker compose (sudo apt install docker-compose-plugin)."
docker info > /dev/null 2>&1 || falla "Tu usuario no puede usar Docker: sudo usermod -aG docker $USER y vuelve a entrar."
command -v openssl > /dev/null || falla "Instala openssl: sudo apt install -y openssl"
echo "git, docker y docker compose OK"

paso "Código en $DESTINO (rama $RAMA)"
if [ -d "$DESTINO/.git" ]; then
    git -C "$DESTINO" fetch origin "$RAMA"
    git -C "$DESTINO" checkout "$RAMA"
    git -C "$DESTINO" pull --ff-only origin "$RAMA"
else
    if [ ! -w "$(dirname "$DESTINO")" ]; then
        sudo mkdir -p "$DESTINO" && sudo chown "$(id -u):$(id -g)" "$DESTINO"
    fi
    git clone --branch "$RAMA" "$REPO" "$DESTINO"
fi
cd "$DESTINO"

paso "Configuración (.env.produccion)"
if [ -f .env.produccion ]; then
    echo "Ya existe .env.produccion: se conserva (edítalo a mano si hace falta)."
else
    [ -n "${DOMINIO:-}" ] || read -rp "Dominio base (p. ej. minimarket.gespro.io): " DOMINIO
    [ -n "${DOMINIO:-}" ] || falla "Falta DOMINIO."
    secreto() { openssl rand -hex 24; }
    cp .env.produccion.example .env.produccion
    sed -i \
        -e "s|^DOMINIO=.*|DOMINIO=${DOMINIO}|" \
        -e "s|^PUERTO_APP=.*|PUERTO_APP=${PUERTO}|" \
        -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
        -e "s|^POSTGRES_SUPERUSER_PASSWORD=.*|POSTGRES_SUPERUSER_PASSWORD=$(secreto)|" \
        -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(secreto)|" \
        -e "s|^DB_OWNER_PASSWORD=.*|DB_OWNER_PASSWORD=$(secreto)|" \
        -e "s|^DB_PLATFORM_PASSWORD=.*|DB_PLATFORM_PASSWORD=$(secreto)|" \
        .env.produccion
    chmod 600 .env.produccion
    echo "Creado con contraseñas y APP_KEY aleatorias. Guarda una copia de APP_KEY fuera del VPS."
fi
valor() { grep -E "^$1=" .env.produccion | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DOMINIO="$(valor DOMINIO)"
PUERTO="$(valor PUERTO_APP)"

if ! docker ps --format '{{.Names}}' | grep -q '^minimarket-app-'; then
    if (ss -ltn 2>/dev/null || netstat -ltn 2>/dev/null) | grep -qE "[:.]${PUERTO}\b"; then
        falla "El puerto ${PUERTO} ya está en uso. Cambia PUERTO_APP en .env.produccion."
    fi
fi

paso "Construcción y despliegue (la primera vez tarda varios minutos)"
bash scripts/produccion/desplegar.sh

# Nginx vive en /usr/sbin, que no siempre está en el PATH de un usuario normal.
hay_nginx() { command -v nginx > /dev/null || [ -x /usr/sbin/nginx ] || systemctl is-active --quiet nginx 2>/dev/null; }
if [ "${NGINX:-$(hay_nginx && echo true || echo false)}" = "true" ]; then
    paso "Sitio de Nginx para ${DOMINIO} y *.${DOMINIO}"
    sed -e "s|__DOMINIO__|${DOMINIO}|g" -e "s|__PUERTO__|${PUERTO}|g" docker/produccion/nginx.conf.example > /tmp/minimarket.nginx
    if [ ! -f "/etc/letsencrypt/live/${DOMINIO}/fullchain.pem" ]; then
        # Sin certificado, el bloque 443 rompería `nginx -t` para TODOS los sitios del VPS: primero solo el
        # bloque del puerto 80 (sirve el desafío de Let's Encrypt); certificado.sh instala el sitio completo.
        awk '{ print } /^}$/ { exit }' /tmp/minimarket.nginx > /tmp/minimarket.nginx.http
        mv /tmp/minimarket.nginx.http /tmp/minimarket.nginx
    fi
    sudo cp /tmp/minimarket.nginx /etc/nginx/sites-available/minimarket
    sudo ln -sfn /etc/nginx/sites-available/minimarket /etc/nginx/sites-enabled/minimarket
    if sudo /usr/sbin/nginx -t; then
        sudo systemctl reload nginx
    else
        sudo rm -f /etc/nginx/sites-enabled/minimarket
        falla "nginx -t falló: se quitó el sitio para no afectar a las otras apps. Revisa /etc/nginx/sites-available/minimarket."
    fi
    IP_VPS="$(curl -4 -fsS --max-time 5 https://ifconfig.me 2>/dev/null || true)"
    IP_DNS="$(getent ahostsv4 "${DOMINIO}" 2>/dev/null | awk 'NR==1 { print $1 }')"
    if [ -n "$IP_VPS" ] && [ "$IP_DNS" = "$IP_VPS" ]; then
        paso "Certificado HTTPS (Let's Encrypt)"
        bash scripts/produccion/certificado.sh "${CERTBOT_EMAIL:-}"
    else
        echo "El DNS de ${DOMINIO} todavía no apunta a este VPS (${IP_VPS:-IP desconocida}); DNS responde: ${IP_DNS:-nada}."
        echo "Crea los registros A (paso 1 de docs/15-despliegue-vps.md) y luego: sudo bash scripts/produccion/certificado.sh tu-correo"
    fi
fi

cat <<FIN

✔ Instalado en ${DESTINO}. La app responde en http://127.0.0.1:${PUERTO}.
Siguientes pasos (docs/15-despliegue-vps.md):
  1. DNS: registros A de ${DOMINIO} y *.${DOMINIO} hacia la IP de este VPS.
  2. Certificado HTTPS y Nginx.
  3. Cuenta del panel:   docker compose -f compose.prod.yml --env-file .env.produccion exec app php artisan platform:create-admin tu-correo@gespro.io
  4. Primer minimarket:  https://negocios.${DOMINIO} o
                         docker compose -f compose.prod.yml --env-file .env.produccion exec app php artisan tenants:create mitienda "Mi Tienda"
  5. Padrón de SUNAT (≈25 min la primera vez):
                         docker compose -f compose.prod.yml --env-file .env.produccion exec tareas php artisan sunat:padron-import
FIN
