# 15 — Despliegue en el VPS (paso a paso)

Estado: **Aprobado** (2026-12-02). Complementa [05 — Infraestructura Docker](05-infraestructura-docker.md).

Esta guía instala Hyper MiniMarket en un VPS que ya tiene otras apps (en `/var/www`) con Nginx en los puertos 80/443. La app corre en Docker y escucha solo en `127.0.0.1:8095`. Nginx del VPS pone el HTTPS y le reenvía el tráfico.

```
Internet ─▶ Nginx del VPS (80/443) ─┬─▶ 127.0.0.1:8095 ─▶ minimarket-app   (FrankenPHP)
                                     │                     minimarket-cola · minimarket-tareas
                                     │                     postgres · redis · redis-cache   (sin puertos publicados)
                                     └─▶ las otras apps de /var/www (sin cambios)
```

Dominio de ejemplo: `minimarket.gespro.io`. Cada parte de la app vive en su propio subdominio:

| URL | Qué es |
|---|---|
| `https://admin.minimarket.gespro.io` | Panel de la plataforma (tú) |
| `https://negocios.minimarket.gespro.io` | Registro de minimarkets nuevos |
| `https://{slug}.minimarket.gespro.io` | Cada minimarket: su caja, su panel y su tienda online |
| `https://minimarket.gespro.io` | Marketplace (Fase 6). Hoy responde 404 |

## Archivos

| Archivo | Para qué |
|---|---|
| `docker/produccion/Dockerfile` | Imagen única: PHP 8.4 + FrankenPHP, Composer sin dev y assets de Vite ya compilados. Corre como `www-data`. |
| `docker/produccion/iniciar.sh` | Arranque según el rol: `web`, `cola` o `tareas`. Ejecuta `php artisan optimize`. |
| `docker/produccion/php.ini` | OPcache sin revisar archivos y límites de subida. |
| `docker/produccion/nginx.conf.example` | Sitio de Nginx para el dominio y `*.dominio`. |
| `compose.prod.yml` | Servicios `app`, `cola`, `tareas`, `postgres`, `redis` y `redis-cache`, con límites de CPU y memoria. |
| `.env.produccion.example` | Variables. El instalador crea `.env.produccion`, que nunca va a git. |
| `scripts/produccion/instalar-vps.sh` | Clona desde GitHub, genera contraseñas y `APP_KEY`, despliega e instala el sitio de Nginx. |
| `scripts/produccion/certificado.sh` | Certificado de Let's Encrypt para el dominio y cada minimarket, y sitio completo de Nginx. |
| `scripts/produccion/desplegar.sh` | Hace cada actualización y vuelve a la imagen anterior si la nueva no responde. |
| `scripts/produccion/respaldo.sh` | Respaldo diario de la base y los archivos, con 14 días de retención. |

---

## Paso 0 — En tu PC: sube la rama

```bash
git push origin emes
```

El VPS clona desde GitHub. Lo que no esté subido no se despliega.

## Paso 1 — DNS (Hostinger)

El DNS de `gespro.io` está en Hostinger (nameservers `ns1/ns2.dns-parking.com`). La web actual de gespro.io no se toca: solo se agrega el subdominio `minimarket`.

1. En el VPS, averigua su IP pública: `curl -4 ifconfig.me`. También aparece en hPanel → *VPS* → *Resumen*.
2. En hPanel → *Dominios* → `gespro.io` → *DNS / Nameservers* → *Administrar registros DNS*, agrega:

| Tipo | Nombre | Apunta a | TTL |
|---|---|---|---|
| A | `minimarket` | IP del VPS | 3600 |
| A | `*.minimarket` | IP del VPS | 3600 |

El registro comodín (`*.minimarket`) hace que cada minimarket nuevo resuelva sin tocar el DNS otra vez. Si el VPS tiene IPv6, puedes agregar los mismos dos nombres como **AAAA**. No agregues un AAAA con una IP que el VPS no tenga: Let's Encrypt lo prueba primero y fallaría.

Comprueba la propagación en el VPS (de 5 a 30 minutos):

```bash
getent hosts minimarket.gespro.io          # debe dar la IP del VPS
getent hosts prueba.minimarket.gespro.io   # también (comodín)
```

## Paso 2 — Revisa el VPS

Conéctate como `gerente` y comprueba que haya lugar para la app:

```bash
docker --version && docker compose version   # Docker 24+ con el plugin compose
nginx -v                                     # Nginx del VPS
free -h                                      # memoria: la app usa hasta ~3.5 GB con todos sus topes
df -h /                                      # disco: deja ≥ 10 GB libres (el padrón de SUNAT ocupa ~2.5 GB)
ss -ltn | grep 8095                          # debe salir vacío; si no, usa otro PUERTO
```

Si tu usuario no puede usar Docker sin `sudo`:

```bash
sudo usermod -aG docker gerente   # luego cierra la sesión SSH y vuelve a entrar
```

Si el VPS tiene poca memoria (menos de 4 GB), baja los topes de `deploy.resources.limits` en `compose.prod.yml` antes de desplegar. Por ejemplo, `postgres` a `1G` y `app` a `768M`.

## Paso 3 — Clona e instala (un comando)

**Si el repositorio es público:**

```bash
curl -fsSL https://raw.githubusercontent.com/catvAlbuss/minimarketsystem/emes/scripts/produccion/instalar-vps.sh \
    | DOMINIO=minimarket.gespro.io bash
```

**Si el repositorio es privado**, crea una *deploy key* de solo lectura:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/minimarket_deploy -N "" -C "vps-minimarket"
cat ~/.ssh/minimarket_deploy.pub
# GitHub → repositorio → Settings → Deploy keys → Add deploy key (pega la clave; sin permiso de escritura)
cat >> ~/.ssh/config <<'EOF'
Host github-minimarket
    HostName github.com
    IdentityFile ~/.ssh/minimarket_deploy
    IdentitiesOnly yes
EOF
git clone -b emes git@github-minimarket:catvAlbuss/minimarketsystem.git /tmp/mm-instalador
DOMINIO=minimarket.gespro.io REPO=git@github-minimarket:catvAlbuss/minimarketsystem.git \
    bash /tmp/mm-instalador/scripts/produccion/instalar-vps.sh
rm -rf /tmp/mm-instalador
```

El instalador hace esto:

1. Comprueba git, Docker y docker compose.
2. Clona la rama `emes` en `/var/www/minimarket`. Si la carpeta ya existe, solo la actualiza.
3. Crea `.env.produccion` con contraseñas y `APP_KEY` aleatorias, con permisos `600`. Si el archivo ya existe, lo conserva.
4. Construye la imagen, la primera vez en unos 5–10 minutos.
5. Levanta PostgreSQL y Redis.
6. Migra la base y carga roles, permisos y planes.
7. Levanta `app`, `cola` y `tareas` y comprueba `/up`.
8. Instala el sitio de Nginx y, si el DNS ya apunta al VPS, el certificado HTTPS (paso 5).

Variables opcionales del instalador:

- `DESTINO`: carpeta de instalación (`/var/www/minimarket`);
- `RAMA`: rama a desplegar (`emes`);
- `PUERTO`: puerto local de la app (`8095`);
- `NGINX`: `true` o `false` para instalar o no el sitio de Nginx.

**Guarda ya una copia de `APP_KEY`** en tu gestor de contraseñas: `grep APP_KEY /var/www/minimarket/.env.produccion`. Sin ella no se pueden descifrar los tokens y las llaves guardados (APIsPERU, Culqi).

## Paso 4 — Completa `.env.produccion`

```bash
cd /var/www/minimarket
nano .env.produccion
```

| Variable | Qué poner |
|---|---|
| `APISPERU_TOKEN` | El token de la cuenta de Hyper en APIsPERU (consultas DNI incluidas en los planes). |
| `MAIL_*` | SMTP de tu proveedor (Resend, Postmark, SES o el correo de gespro.io). Con `MAIL_MAILER=log` no sale ningún correo. |
| `MAIL_FROM_ADDRESS` | Remitente, p. ej. `no-reply@gespro.io`. Configura SPF y DKIM en el DNS. |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | Llaves de Cloudflare Turnstile ([05](05-infraestructura-docker.md)). Con ellas, pon `STOREFRONT_REQUIRE_CAPTCHA=true`. |

Aplica los cambios:

```bash
bash scripts/produccion/desplegar.sh
```

## Paso 5 — Certificado HTTPS (automático)

Si el DNS ya apunta al VPS, el instalador del paso 3 lo hace solo. Si no, ejecútalo cuando el DNS haya propagado:

```bash
cd /var/www/minimarket && sudo bash scripts/produccion/certificado.sh tu-correo@gespro.io
```

`certificado.sh`:

1. Instala certbot si falta.
2. Pide un certificado de Let's Encrypt por HTTP-01 (sirve con el DNS de Hostinger). Cubre `minimarket.gespro.io`, `admin.`, `negocios.` y **un subdominio por cada minimarket** registrado en la base.
3. Instala el sitio completo de Nginx (HTTP → HTTPS y proxy a la app). Prueba `nginx -t` y, si falla, restaura el sitio anterior.
4. Deja la renovación automática (temporizador de certbot) con recarga de Nginx.

**Minimarkets nuevos con HTTPS solos.** Agrega en el crontab de **root** (`sudo crontab -e`):

```
*/10 * * * * bash /var/www/minimarket/scripts/produccion/certificado.sh >> /var/log/minimarket-certificado.log 2>&1
```

Cada 10 minutos agrega al certificado los subdominios de los minimarkets nuevos. Si no hay ninguno nuevo, no hace nada.

**Más adelante (más de ~90 minimarkets):** el límite es de 100 nombres por certificado. Pasa a un comodín `*.minimarket.gespro.io` por DNS-01: mueve el DNS de gespro.io a Cloudflare (gratis) y usa `certbot-dns-cloudflare`.

Pruebas:

```bash
curl -I https://admin.minimarket.gespro.io     # 302 hacia /login
curl -I https://negocios.minimarket.gespro.io  # 200
```

## Paso 6 — Tu cuenta del panel de plataforma

```bash
cd /var/www/minimarket
docker compose -f compose.prod.yml --env-file .env.produccion exec app \
    php artisan platform:create-admin tu-correo@gespro.io --name="Tu nombre"
```

La contraseña aparece **una sola vez**: guárdala. Entra en `https://admin.minimarket.gespro.io`. En producción el 2FA es obligatorio: ten a mano tu app de autenticación.

## Paso 7 — El primer minimarket

Hay dos caminos:

- **El dueño se registra solo** en `https://negocios.minimarket.gespro.io`, con el plan de prueba de 14 días.
- **Lo creas tú:**

  ```bash
  docker compose -f compose.prod.yml --env-file .env.produccion exec app \
      php artisan tenants:create mitienda "Mi Tienda"
  ```

  Luego crea su dueño (rol root; la contraseña se muestra una sola vez):

  ```bash
  docker compose -f compose.prod.yml --env-file .env.produccion exec app \
      php artisan tenants:create-owner mitienda dueno@correo.com --name="Nombre"
  ```

  Queda en `https://mitienda.minimarket.gespro.io`. El cron del paso 5 le pone HTTPS en menos de 10 minutos; para no esperar, ejecuta `sudo bash scripts/produccion/certificado.sh`.

## Paso 8 — Padrón de SUNAT (RUC gratis)

El servicio `tareas` lo descarga e importa cada noche a las 04:30, hora de Lima. La primera carga tarda unos 25 minutos y conviene lanzarla a mano:

```bash
docker compose -f compose.prod.yml --env-file .env.produccion exec -d tareas php artisan sunat:padron-import
docker compose -f compose.prod.yml --env-file .env.produccion logs -f tareas   # Ctrl+C para salir
```

## Paso 9 — Respaldos diarios

```bash
crontab -e
# agrega:
0 3 * * * cd /var/www/minimarket && bash scripts/produccion/respaldo.sh >> respaldos/respaldo.log 2>&1
```

Los respaldos quedan en `/var/www/minimarket/respaldos/` (14 días). Cada uno tiene:

- la base de datos, sin el padrón de SUNAT porque se vuelve a descargar;
- los archivos: logos, fotos de productos y capturas de pago.

Copia esa carpeta y `.env.produccion` **fuera del VPS** (rclone/restic a B2, S3 o Drive). Las instrucciones de restauración están en la cabecera de `respaldo.sh`.

---

## Actualizar a una versión nueva

En tu PC, `git push origin emes`. En el VPS:

```bash
cd /var/www/minimarket && git pull --ff-only && bash scripts/produccion/desplegar.sh
```

`desplegar.sh`:

1. Guarda la imagen actual como `minimarket:anterior`.
2. Construye la nueva.
3. Migra.
4. Reinicia `app`, `cola` y `tareas`.
5. Comprueba `/up`. Si no responde, vuelve a la imagen anterior y muestra los registros.

Las migraciones ya aplicadas no se deshacen solas. Por eso cada migración debe ser compatible con la versión anterior del código.

## Comandos útiles

```bash
cd /var/www/minimarket
alias mm='docker compose -f compose.prod.yml --env-file .env.produccion'

mm ps                                   # estado de los servicios
mm logs -f app                          # registros de la web (también: cola, tareas)
mm exec app php artisan about           # entorno, cachés y drivers
mm exec postgres psql -U postgres minimarket          # consola SQL (superusuario)
mm restart cola                         # reinicia la cola tras un cambio de .env (o usa desplegar.sh)
mm down                                 # detiene todo (los datos quedan en los volúmenes)
```

## Problemas comunes

| Síntoma | Causa y solución |
|---|---|
| `502 Bad Gateway` | Si `/var/log/nginx/error.log` dice «upstream sent too big header», vuelve a ejecutar `certificado.sh` para instalar el sitio con el búfer de 32 KB. Si no, la app no está arriba o cambió el puerto. Revisa `mm ps` y `mm logs app`. El puerto de `.env.produccion` (`PUERTO_APP`) debe ser el mismo del sitio de Nginx. |
| La app no arranca: «Configura TURNSTILE_SITE_KEY…» | Pon las llaves de Turnstile o `STOREFRONT_REQUIRE_CAPTCHA=false`. |
| La app no arranca: «cookie de sesión debe ser Secure» | No definas `SESSION_DOMAIN` en `.env.produccion`. |
| `404` en `{slug}.minimarket.gespro.io` | No existe un minimarket con ese slug (paso 7), o el DNS comodín no apunta al VPS (paso 1). |
| Todos los clientes comparten el límite de peticiones | `TRUSTED_PROXIES` no incluye la red de Docker. Revisa el valor del ejemplo. |
| «Tu plan no incluye consultas DNI» | Falta `APISPERU_TOKEN` en `.env.produccion`, o el plan del minimarket tiene 0 consultas. |
| Advertencia de certificado en un subdominio | Ese minimarket es nuevo y el cron aún no pasó: `sudo bash scripts/produccion/certificado.sh`. Revisa `/var/log/minimarket-certificado.log`. |

## Modo tienda: una PC con Docker dentro del local

Para probar en la tienda física sin depender del VPS: la misma imagen de producción corre en una PC del local y la usan las PCs y celulares de la misma red Wi-Fi.

**Archivos**: `compose.tienda.yml` (se suma a `compose.prod.yml`), `docker/tienda/Caddyfile` (HTTPS con certificado propio en la IP de la PC), `scripts/tienda/instalar.sh` y `scripts/tienda/dc.sh`.

**Requisitos de la PC**:

- Docker Desktop encendido. En Windows, además Git for Windows; los comandos se escriben en «Git Bash» o en una terminal de WSL.
- Internet la primera vez: se descargan imágenes y dependencias y la construcción tarda de 10 a 20 minutos. Después funciona sin internet, salvo Open Food Facts y las consultas de DNI.
- Unos 4 GB de RAM libres.

**Instalación**:

```bash
git clone -b emes https://github.com/catvAlbuss/minimarketsystem.git
cd minimarketsystem
bash scripts/tienda/instalar.sh
```

El script:

1. Detecta la IP de la PC en la red y pregunta antes de usarla.
2. Crea `.env.produccion` con contraseñas aleatorias. El padrón de SUNAT no se descarga cada noche en este modo.
3. Construye y migra (con `desplegar.sh`).
4. Crea el minimarket (`tienda`), asociado a la IP y a `localhost`.
5. Crea el dueño y muestra su contraseña una sola vez.

**Uso**:

- Entra a `https://IP-de-la-PC` desde cualquier equipo de la red. La primera vez aparece «La conexión no es privada»: pulsa «Configuración avanzada» y luego «Continuar». Es el certificado propio de la PC; hace falta HTTPS para la sesión segura y para la cámara de los celulares.
- La pistola USB se conecta a cualquier PC con el navegador abierto en Productos o en Inventario → Conteo.

**Si algo cambia**:

- Si la IP cambia (otro router o reinicio del router), vuelve a ejecutar `bash scripts/tienda/instalar.sh`. Los datos se conservan y la IP nueva se asocia con `tenants:add-domain`.
- Si los puertos 443 u 80 están ocupados: `PUERTO_HTTPS=8443 PUERTO_HTTP=8080 bash scripts/tienda/instalar.sh`.

**Límites**:

- El minimarket se crea con la prueba gratuita del plan (`TENANCY_TRIAL_PLAN`, 14 días). Al vencer queda en solo lectura.
- No hay panel de plataforma.
- Los datos viven solo en esa PC. Para el inventario real usa el VPS, al que se entra desde cualquier navegador sin instalar nada.

## Ticketera: el ticket sale solo al cobrar

1. Instala el driver de la ticketera y déjala como **impresora predeterminada** de Windows (Configuración → Impresoras; desactiva «Permitir que Windows administre la impresora predeterminada»). Imprime una página de prueba.
2. En la PC de la caja, desde la carpeta del proyecto (o copiando solo el script):
   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\tienda\caja-windows.ps1 -Url https://minimarket.gespro.io
   ```
   En modo tienda, usa la URL que mostró `instalar.sh` (p. ej. `https://192.168.1.50`).
3. Abre **«Hyper Caja»** del escritorio, inicia sesión, cobra una venta y marca **«Imprimir siempre al cobrar»** con el ancho de papel (80 o 58 mm).

El acceso directo abre Chrome con `--kiosk-printing` y un perfil propio (`%LOCALAPPDATA%\HyperCaja`), así no depende de otro Chrome abierto. La caja imprime el ticket en un marco oculto: no abre ventanas ni la bloquea el navegador.

Si sale la ventana de «Imprimir»: Chrome no arrancó desde el acceso directo (ciérralo por completo y ábrelo desde «Hyper Caja»).
