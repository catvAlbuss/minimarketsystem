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
| `scripts/produccion/desplegar.sh` | Hace cada actualización y vuelve a la imagen anterior si la nueva no responde. |
| `scripts/produccion/respaldo.sh` | Respaldo diario de la base y los archivos, con 14 días de retención. |

---

## Paso 0 — En tu PC: sube la rama

```bash
git push origin emes
```

El VPS clona desde GitHub. Lo que no esté subido no se despliega.

## Paso 1 — DNS

En el panel DNS de `gespro.io`, crea dos registros **A** que apunten a la IP del VPS:

| Tipo | Nombre | Valor |
|---|---|---|
| A | `minimarket` | IP del VPS |
| A | `*.minimarket` | IP del VPS |

El registro comodín (`*`) es el que hace que cada minimarket nuevo funcione sin tocar el DNS.

Si el DNS está en Cloudflare, deja ambos registros en **gris** (*DNS only*). El SSL gratuito de Cloudflare no cubre un segundo nivel como `*.minimarket.gespro.io`.

Comprueba la propagación (puede tardar unos minutos):

```bash
dig +short minimarket.gespro.io
dig +short prueba.minimarket.gespro.io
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
8. Instala el sitio de Nginx. Sin certificado, solo el bloque HTTP (ver paso 5).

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

## Paso 5 — Certificado HTTPS

Hace falta un certificado que cubra `minimarket.gespro.io` **y** `*.minimarket.gespro.io`. Un certificado comodín solo se emite con el desafío **DNS-01**.

**Opción A (recomendada si el DNS de gespro.io está en Cloudflare).** La renovación es automática:

```bash
sudo apt install -y certbot python3-certbot-dns-cloudflare
# Cloudflare → My Profile → API Tokens → plantilla "Edit zone DNS", solo la zona gespro.io
sudo mkdir -p /root/.secrets
echo "dns_cloudflare_api_token = TU_TOKEN" | sudo tee /root/.secrets/cloudflare.ini > /dev/null
sudo chmod 600 /root/.secrets/cloudflare.ini
sudo certbot certonly --dns-cloudflare --dns-cloudflare-credentials /root/.secrets/cloudflare.ini \
    --cert-name minimarket.gespro.io -d minimarket.gespro.io -d '*.minimarket.gespro.io'
```

**Opción B (DNS en otro proveedor, comodín manual).** Certbot te pide crear un registro TXT `_acme-challenge.minimarket` y espera a que lo pongas. **Hay que repetirlo cada 90 días**: anótalo en tu calendario o pasa el DNS a Cloudflare.

```bash
sudo certbot certonly --manual --preferred-challenges dns \
    --cert-name minimarket.gespro.io -d minimarket.gespro.io -d '*.minimarket.gespro.io'
```

**Opción C (sin comodín, para empezar ya).** Un certificado con los subdominios concretos, por HTTP-01 y con renovación automática. Cada minimarket nuevo exige volver a ejecutarlo con su subdominio añadido (`--expand`):

```bash
sudo certbot certonly --webroot -w /var/www/html --cert-name minimarket.gespro.io \
    -d minimarket.gespro.io -d admin.minimarket.gespro.io -d negocios.minimarket.gespro.io \
    -d mitienda.minimarket.gespro.io
```

## Paso 6 — Nginx con HTTPS

Con el certificado ya emitido, vuelve a ejecutar el instalador. Detecta el certificado, instala el sitio completo, prueba `nginx -t` y recarga:

```bash
cd /var/www/minimarket && bash scripts/produccion/instalar-vps.sh
```

Si `nginx -t` falla, el script quita el sitio para no afectar a las otras apps y muestra el error.

Para que Nginx recargue los certificados renovados:

```bash
echo 'deploy-hook = systemctl reload nginx' | sudo tee -a /etc/letsencrypt/renewal/minimarket.gespro.io.conf
```

Pruebas:

```bash
curl -I https://admin.minimarket.gespro.io     # 302 hacia /login
curl -I https://negocios.minimarket.gespro.io  # 200
```

## Paso 7 — Tu cuenta del panel de plataforma

```bash
cd /var/www/minimarket
docker compose -f compose.prod.yml --env-file .env.produccion exec app \
    php artisan platform:create-admin tu-correo@gespro.io --name="Tu nombre"
```

La contraseña aparece **una sola vez**: guárdala. Entra en `https://admin.minimarket.gespro.io`. En producción el 2FA es obligatorio: ten a mano tu app de autenticación.

## Paso 8 — El primer minimarket

Hay dos caminos:

- **El dueño se registra solo** en `https://negocios.minimarket.gespro.io`, con el plan de prueba de 14 días.
- **Lo creas tú:**

  ```bash
  docker compose -f compose.prod.yml --env-file .env.produccion exec app \
      php artisan tenants:create mitienda "Mi Tienda"
  ```

  Queda en `https://mitienda.minimarket.gespro.io`. Si usaste la opción C del paso 5, agrega ese subdominio al certificado con `--expand`.

## Paso 9 — Padrón de SUNAT (RUC gratis)

El servicio `tareas` lo descarga e importa cada noche a las 04:30, hora de Lima. La primera carga tarda unos 25 minutos y conviene lanzarla a mano:

```bash
docker compose -f compose.prod.yml --env-file .env.produccion exec -d tareas php artisan sunat:padron-import
docker compose -f compose.prod.yml --env-file .env.produccion logs -f tareas   # Ctrl+C para salir
```

## Paso 10 — Respaldos diarios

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
| `502 Bad Gateway` | La app no está arriba o cambió el puerto. Revisa `mm ps` y `mm logs app`. El puerto de `.env.produccion` (`PUERTO_APP`) debe ser el mismo del sitio de Nginx. |
| La app no arranca: «Configura TURNSTILE_SITE_KEY…» | Pon las llaves de Turnstile o `STOREFRONT_REQUIRE_CAPTCHA=false`. |
| La app no arranca: «cookie de sesión debe ser Secure» | No definas `SESSION_DOMAIN` en `.env.produccion`. |
| `404` en `{slug}.minimarket.gespro.io` | No existe un minimarket con ese slug (paso 8), o el DNS comodín no apunta al VPS (paso 1). |
| Todos los clientes comparten el límite de peticiones | `TRUSTED_PROXIES` no incluye la red de Docker. Revisa el valor del ejemplo. |
| «Tu plan no incluye consultas DNI» | Falta `APISPERU_TOKEN` en `.env.produccion`, o el plan del minimarket tiene 0 consultas. |
| Advertencia de certificado en un subdominio | El certificado no cubre ese subdominio: usa el comodín (opciones A o B) o `--expand` (opción C). |
