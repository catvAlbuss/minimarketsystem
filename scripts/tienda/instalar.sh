#!/usr/bin/env bash
# Hyper MiniMarket en una PC con Docker dentro de la tienda (modo tienda). Funciona en Linux, macOS y
# Windows (Docker Desktop + «Git Bash» o una terminal de WSL). Desde la carpeta del proyecto clonado:
#
#   git clone -b emes https://github.com/catvAlbuss/minimarketsystem.git
#   cd minimarketsystem
#   bash scripts/tienda/instalar.sh
#
# Se puede volver a ejecutar: actualiza el código, conserva la base de datos y, si la IP de la PC cambió,
# la vuelve a asociar al minimarket. Variables opcionales:
#   IP_TIENDA     IP de esta PC en la red de la tienda   (por defecto: la detecta)
#   TIENDA_SLUG   identificador del minimarket           (por defecto: tienda)
#   TIENDA_NOMBRE nombre comercial                       (por defecto: lo pregunta)
#   DUENO_EMAIL   correo del dueño                       (por defecto: lo pregunta)
#   PUERTO_HTTPS  puerto HTTPS en la red                 (por defecto 443; usa 8443 si 443 está ocupado)
#   PUERTO_HTTP   puerto HTTP que redirige a HTTPS       (por defecto 80; usa 8080 si 80 está ocupado)
#   PUERTO_APP    puerto interno de la app (127.0.0.1)   (por defecto 8095)
#   ACTUALIZAR    false = no hace git pull               (por defecto true)
set -euo pipefail
cd "$(dirname "$0")/../.."
# Git Bash convierte los argumentos que parecen rutas (/app/...) a rutas de Windows: se desactiva.
export MSYS_NO_PATHCONV=1

ENV=.env.produccion
paso() { printf '\n\033[1m▸ %s\033[0m\n' "$*"; }
falla() { printf '\033[31m✘ %s\033[0m\n' "$*" >&2; exit 1; }
interactivo() { [ -t 0 ]; }
valor() { { grep -E "^$1=" "$ENV" 2>/dev/null || true; } | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
# Reemplaza o agrega CLAVE=valor sin `sed -i` (cambia entre Linux, macOS y Git Bash).
fijar() {
    awk -v clave="$1" -v valor="$2" '
        BEGIN { hecho = 0 }
        index($0, clave "=") == 1 { print clave "=" valor; hecho = 1; next }
        { print }
        END { if (!hecho) print clave "=" valor }
    ' "$ENV" > "$ENV.tmp" && mv "$ENV.tmp" "$ENV"
}
secreto() { openssl rand -hex 24; }
dc() { docker compose -f compose.prod.yml -f compose.tienda.yml --env-file "$ENV" "$@"; }
artisan() { dc exec -T app php artisan "$@"; }

es_windows() { case "$(uname -s)" in MINGW* | MSYS* | CYGWIN*) return 0 ;; esac; grep -qi microsoft /proc/version 2>/dev/null; }

detectar_ip() {
    local ip=""
    if es_windows && command -v powershell.exe > /dev/null; then
        # El adaptador con puerta de enlace (Wi-Fi o cable), no los virtuales de Docker/WSL.
        ip="$(powershell.exe -NoProfile -Command \
            "(Get-NetIPConfiguration | Where-Object { \$_.IPv4DefaultGateway -ne \$null -and \$_.NetAdapter.Status -eq 'Up' } | Select-Object -First 1).IPv4Address.IPAddress" \
            2>/dev/null | tr -d '\r' | head -1)"
    elif [ "$(uname -s)" = "Darwin" ]; then
        ip="$(ipconfig getifaddr en0 2>/dev/null || ipconfig getifaddr en1 2>/dev/null || true)"
    elif command -v ip > /dev/null; then
        ip="$(ip route get 1.1.1.1 2>/dev/null | awk '{ for (i = 1; i <= NF; i++) if ($i == "src") { print $(i + 1); exit } }')"
    fi
    printf '%s' "$ip"
}

puerto_ocupado() {
    if command -v ss > /dev/null; then ss -ltn 2>/dev/null | grep -qE "[:.]$1\b"
    elif command -v netstat > /dev/null; then netstat -an 2>/dev/null | grep -iE "listen" | grep -qE "[:.]$1\b"
    else return 1; fi
}

paso "Requisitos"
command -v git > /dev/null || falla "Instala Git (en Windows: https://git-scm.com/download/win)."
command -v docker > /dev/null || falla "Instala Docker Desktop: https://www.docker.com/products/docker-desktop/"
docker compose version > /dev/null 2>&1 || falla "Falta docker compose (viene con Docker Desktop)."
docker info > /dev/null 2>&1 || falla "Docker no está encendido: abre Docker Desktop y espera a que diga «Engine running»."
command -v openssl > /dev/null || falla "Falta openssl (viene con Git Bash; en Linux: sudo apt install -y openssl)."
command -v curl > /dev/null || falla "Falta curl."
echo "git, docker, docker compose, openssl y curl OK"

if [ "${ACTUALIZAR:-true}" = "true" ] && [ -d .git ]; then
    paso "Código (rama $(git rev-parse --abbrev-ref HEAD))"
    git pull --ff-only || echo "No se pudo actualizar (¿sin internet o con cambios locales?): se usa el código actual."
fi

paso "IP de esta PC en la red de la tienda"
IP="${IP_TIENDA:-$(detectar_ip)}"
if interactivo; then
    read -rp "IP detectada: ${IP:-ninguna}. Enter para usarla o escribe otra: " otra
    IP="${otra:-$IP}"
fi
[[ "$IP" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]] || falla "IP no válida: «$IP». Pásala así: IP_TIENDA=192.168.1.50 bash scripts/tienda/instalar.sh"
echo "Se usará $IP"

paso "Configuración ($ENV)"
if [ ! -f "$ENV" ]; then
    cp .env.produccion.example "$ENV"
    fijar DOMINIO tienda.hyper.local
    fijar PUERTO_APP "${PUERTO_APP:-8095}"
    fijar APP_KEY "base64:$(openssl rand -base64 32)"
    fijar POSTGRES_SUPERUSER_PASSWORD "$(secreto)"
    fijar DB_PASSWORD "$(secreto)"
    fijar DB_OWNER_PASSWORD "$(secreto)"
    fijar DB_PLATFORM_PASSWORD "$(secreto)"
    # El padrón de SUNAT pesa ≈18 M de filas: no se descarga cada noche en la PC de la tienda.
    fijar SUNAT_PADRON_SCHEDULE false
    fijar COMPOSE_EXTRA compose.tienda.yml
    fijar SERVICIOS_EXTRA caddy
    chmod 600 "$ENV" 2>/dev/null || true
    echo "Creado con contraseñas aleatorias."
else
    echo "Ya existe: se conserva (solo se actualizan la IP y los puertos)."
fi
PUERTO_HTTPS="${PUERTO_HTTPS:-$(valor PUERTO_HTTPS)}"; PUERTO_HTTPS="${PUERTO_HTTPS:-443}"
PUERTO_HTTP="${PUERTO_HTTP:-$(valor PUERTO_HTTP)}"; PUERTO_HTTP="${PUERTO_HTTP:-80}"
URL="https://${IP}"; [ "$PUERTO_HTTPS" = "443" ] || URL="${URL}:${PUERTO_HTTPS}"
fijar IP_TIENDA "$IP"
fijar URL_TIENDA "$URL"
fijar PUERTO_HTTPS "$PUERTO_HTTPS"
fijar PUERTO_HTTP "$PUERTO_HTTP"

if ! dc ps --status running --services 2>/dev/null | grep -qx caddy; then
    for puerto in "$PUERTO_HTTPS" "$PUERTO_HTTP" "$(valor PUERTO_APP)"; do
        if puerto_ocupado "$puerto"; then
            falla "El puerto $puerto ya está en uso en esta PC. Vuelve a ejecutar con otro, p. ej.: PUERTO_HTTPS=8443 PUERTO_HTTP=8080 PUERTO_APP=8096 bash scripts/tienda/instalar.sh"
        fi
    done
fi

paso "Construcción y arranque (la primera vez tarda 10–20 min y necesita internet)"
bash scripts/produccion/desplegar.sh

paso "Minimarket"
SLUG="${TIENDA_SLUG:-tienda}"
CREDENCIALES=""
if salida="$(artisan tenants:add-domain "$SLUG" "$IP" 2>&1)"; then
    artisan tenants:add-domain "$SLUG" localhost > /dev/null 2>&1 || true
    echo "«$SLUG» ya existía: responde en $IP. Sus datos y usuarios se conservan."
elif printf '%s' "$salida" | grep -q "No existe"; then
    NOMBRE="${TIENDA_NOMBRE:-}"
    if [ -z "$NOMBRE" ] && interactivo; then read -rp "Nombre del minimarket (p. ej. Bodega Rosita): " NOMBRE; fi
    NOMBRE="${NOMBRE:-Mi Tienda}"
    EMAIL="${DUENO_EMAIL:-}"
    if [ -z "$EMAIL" ] && interactivo; then read -rp "Correo del dueño (para entrar al sistema): " EMAIL; fi
    EMAIL="${EMAIL:-dueno@tienda.local}"
    artisan tenants:create "$SLUG" "$NOMBRE" --domain="$IP" --domain=localhost > /dev/null
    CREDENCIALES="$(artisan tenants:create-owner "$SLUG" "$EMAIL")"
    echo "Creado «$NOMBRE»."
else
    printf '%s\n' "$salida"
    falla "No se pudo asociar la IP al minimarket."
fi

cat <<FIN

══════════════════════════════════════════════════════════════════════
 ✔ Hyper MiniMarket listo en esta PC

   En esta PC:                 https://localhost$( [ "$PUERTO_HTTPS" = "443" ] || printf ':%s' "$PUERTO_HTTPS" )
   Celulares y otras PCs       ${URL}
   (misma red Wi-Fi):
FIN
if [ -n "$CREDENCIALES" ]; then
    printf '\n%s\n' "$CREDENCIALES"
    echo "   ⚠ Anota la contraseña: no se vuelve a mostrar."
fi
cat <<FIN

   La primera vez el navegador dice «La conexión no es privada»: es el certificado propio de esta PC.
   Pulsa «Configuración avanzada» → «Continuar a ${IP}». En cada celular, una sola vez.

   Pistola de códigos (USB): conéctala a cualquier PC, abre Productos o Inventario → Conteo y dispara.
   Celular como lector: Chrome en Android, botón «Cámara» (en iPhone todavía no).

   Comandos (desde esta carpeta):
     Estado:        bash scripts/tienda/dc.sh ps
     Errores:       bash scripts/tienda/dc.sh logs --tail=100 app
     Apagar:        bash scripts/tienda/dc.sh stop
     Encender:      bash scripts/tienda/dc.sh start
     Actualizar:    bash scripts/tienda/instalar.sh
     Otro usuario:  bash scripts/tienda/dc.sh exec app php artisan tenants:create-owner ${SLUG} correo@ejemplo.pe

   Si la PC cambia de IP (otro router o Wi-Fi), vuelve a ejecutar: bash scripts/tienda/instalar.sh
══════════════════════════════════════════════════════════════════════
FIN
