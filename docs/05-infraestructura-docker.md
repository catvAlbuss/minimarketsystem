# 05 — Infraestructura con Docker (VPS propio)

> Estado: En revisión · Actualizado: 2026-11-27
> Despliegue en un **VPS propio** donde cada app de `~/hyper/apps` corre en su propio entorno de contenedores. Se sigue el mismo patrón que MultiFarma para que todas las apps se operen igual.

## 1. Principios

- **Cada app es un proyecto compose independiente**, con su propia red interna, su PostgreSQL, su Redis y sus volúmenes. Ninguna app comparte base de datos ni Redis con otra. (`~/hyper/core/compose.shared.yml` con `hyper-postgres` **no** se usa para MiniMarket.)
- **Una sola imagen** de la app (FrankenPHP + PHP 8.4, igual que MultiFarma) que se ejecuta con distintos comandos: `web`, `cola`, `tareas`.
- **Un proxy de borde compartido** en el VPS es lo único común: recibe 80/443 y enruta por dominio a cada app.
- Todo corre en Docker también en desarrollo: en la máquina solo hacen falta Docker y git.

## 2. Servicios de MiniMarket

| Servicio | Imagen | Rol | Dev | Prod |
|----------|--------|-----|-----|------|
| `app` | `dunglas/frankenphp:1-php8.4` (multi-stage) | Web (Laravel + assets compilados) | ✅ | ✅ |
| `cola` | misma imagen | `queue:work` / Horizon: colas `sunat`, `mail`, `marketplace`, `default` | ✅ | ✅ |
| `tareas` | misma imagen | `schedule:work`: suscripciones, Culqi, resúmenes, limpieza | ✅ | ✅ |
| `postgres` | `postgres:18-alpine` | BD con roles `mini_owner` / `mini_app` / `mini_platform`, `pg_trgm`, `unaccent` | ✅ | ✅ |
| `redis` | `redis:7-alpine` | caché, sesiones, colas, rate limiting, locks | ✅ | ✅ |
| `mailpit` | `axllent/mailpit` | captura de correos | ✅ | ❌ |
| `vite` | `node:22` | HMR | ✅ | ❌ |
| `k6` (perfil `carga`) | `grafana/k6` | pruebas de carga ([08](08-rendimiento-y-escala.md)) | opcional | ❌ |

Extensiones PHP: `pdo_pgsql`, `pgsql`, `redis`, `intl`, `gd`, `zip`, `bcmath`, `gmp`, `pcntl`, `opcache`, `exif`.

## 3. Archivos

```
docker/
  dev/Dockerfile, dev/php.ini
  produccion/Dockerfile, produccion/iniciar.sh, produccion/php.ini   # mismo esquema que MultiFarma
  postgres/initdb/01-roles-and-databases.sh                         # roles mini_*, extensiones
compose.dev.yml
compose.prod.yml
compose.prod.proxy.yml        # la app escucha en la red del proxy de borde, sin publicar 80/443
mini                          # CLI de desarrollo, como ./farma: setup, up, down, sh, test, check, fresh, logs, mcp
scripts/produccion/desplegar.sh
.env.example, .env.produccion.example
```

## 4. Desarrollo local (WSL2)

Puertos elegidos para no chocar con las otras apps ya configuradas (gestion-edu 8000/5434/6380…, multifarma 8010/5435/6381…, `hyper-postgres` 5433):

| Servicio | Puerto |
|----------|--------|
| App | 8020 |
| Vite | 5190 |
| PostgreSQL | 5436 |
| Redis | 6382 |
| Mailpit SMTP / UI | 1028 / 8028 |

URLs de desarrollo (`*.localhost` resuelve solo, sin editar `/etc/hosts`). Desde la Fase 2.1 cada minimarket demo tiene su subdominio y `localhost` apunta a `bodega-demo`:

- Marketplace: `http://hyper.localhost:8020`
- Minimarkets demo: `http://bodega-demo.hyper.localhost:8020`, `http://market-norte.hyper.localhost:8020`
- Plataforma: `http://admin.hyper.localhost:8020`
- Correos: `http://localhost:8028`

```bash
./mini setup --demo     # construye, crea .env, instala dependencias dentro del contenedor, migra y carga los 2 minimarkets demo
./mini up | down | logs
./mini check            # Pint, PHPStan, ESLint, Prettier, vue-tsc y tests
./mini test --filter=Tenancy
```

### Estado (2026-11-27)

Implementado y verificado: imagen de desarrollo, servicios `app`, `vite`, `queue`, `scheduler`, `postgres`, `redis`, `mailpit` y el CLI `./mini`.

- **Laravel 13** (desde 2026-11-27), con Inertia 3, spatie/permission 7 y Pest 5, igual que MultiFarma. Pendiente: adoptar la conexión `direct` de Laravel 13 para migraciones; mientras tanto `./mini migrate | seed | test | fresh` inyectan `DB_USERNAME=mini_owner` solo para esos comandos; la web, la cola y el scheduler usan `mini_app`.
- **Puertos**: PostgreSQL, Redis y Mailpit se publican solo en `127.0.0.1`.
- **PHP 8.4**: `composer.json` exige `php ^8.4` (la versión del contenedor y de producción); el PHP 8.3 del WSL ya no sirve para correr la app fuera de Docker.
- **`.env` local**: se pasó de MySQL a PostgreSQL/Redis/Mailpit. La configuración anterior quedó en `.env.backup` (ignorado por git).

## 5. Producción en el VPS

```
Internet ──▶ hyper-edge (Caddy, 80/443) ──┬──▶ minimarket-prod-app:8000     *.hyper.pe, hyper.pe, dominios propios
                                          ├──▶ minimarket-staging-app:8000  *.staging.hyper.pe
                                          ├──▶ multifarma-app:8000
                                          └──▶ gestion-edu / gespro / ...
   red externa "hyper-edge": solo los servicios `app` se conectan a ella
   postgres y redis de cada app: solo en su red interna, sin puertos publicados
```

**Proxy de borde (`~/hyper/core/edge/`)**
- Caddy con un módulo de DNS de tu proveedor (por ejemplo Cloudflare) para el **certificado comodín** `*.hyper.pe` por desafío DNS-01.
- **TLS bajo demanda** para dominios propios de los minimarkets: Caddy pregunta a `http://minimarket-prod-app:8000/internal/tls/allowed?domain=…` y solo emite el certificado si el dominio está verificado en `tenant_domains`.
- Hoy cada app de `~/hyper/apps` publica 80/443 en su `compose.prod.yml`; en un mismo VPS solo una puede hacerlo. Todas deben pasar a su variante `compose.prod.proxy.yml` (MultiFarma ya la tiene) detrás de `hyper-edge`.

**Entornos**: `minimarket-staging` y `minimarket-prod` son proyectos compose distintos, con BD, Redis, volúmenes y `.env` separados.

**Recursos**: límites de CPU y memoria por contenedor (`deploy.resources.limits`) para que una app no deje sin recursos a las demás.

**Despliegue** (`scripts/produccion/desplegar.sh`):
1. GitHub Actions construye la imagen y la publica en GHCR con la etiqueta del commit.
2. En el VPS: `docker compose pull`, luego `php artisan migrate --force` como **job aparte** con `mini_owner`, después `up -d` de `app`, `cola` y `tareas`.
3. Comprobación de salud en `/up`; si falla, se vuelve a la etiqueta anterior.

**Backups** (lección de MultiFarma: el dump no incluye archivos ni la clave):
- `pg_dump` diario con 14 días de retención **más** copia de `storage/app` (logos, certificados, capturas de pago).
- Custodia segura del `APP_KEY`: sin ella no se pueden descifrar los certificados ni las credenciales SOL.
- Copia fuera del VPS (restic hacia S3, B2 o similar); restauración probada cada mes en staging.

**CAPTCHA del checkout (Cloudflare Turnstile)**, antes de abrir la tienda online al público:
1. Crear una cuenta gratuita en Cloudflare → *Turnstile* → *Add widget*.
2. Dominios: el de producción (y `localhost` para probar en desarrollo). Modo recomendado: *Managed*.
3. Copiar la *Site Key* y la *Secret Key* en el `.env`: `TURNSTILE_SITE_KEY` y `TURNSTILE_SECRET_KEY`.
4. Sin las claves el CAPTCHA queda desactivado (no rompe nada); con ellas el carrito muestra la verificación y el servidor la exige.

**Scheduler obligatorio**: el servicio `tareas` (`schedule:work`) debe correr siempre: hace expirar los pedidos online sin confirmar y devuelve su stock (`storefront:expire-pending`).

**Observabilidad**: logs JSON a stdout con `tenant_id`, Sentry para errores, Laravel Pulse para métricas y una alerta si la cola `sunat` se acumula.

## 6. Correo

- Desarrollo: Mailpit.
- Producción: proveedor transaccional (Amazon SES, Postmark o Resend) con SPF, DKIM y DMARC en `hyper.pe`.
- Remitente `"Nombre del minimarket" <no-reply@hyper.pe>` con `Reply-To` del minimarket.
- Todos los correos pasan por la cola `mail` y usan la marca del tenant.
- Correos previstos: bienvenida e invitación del personal, verificación y recuperación de contraseña, cuenta Hyper, pedido recibido / pago verificado / en camino / entregado, comprobante electrónico, stock bajo y productos por vencer, aviso de pago de la suscripción.

## 7. Criterios de aceptación

- En una máquina limpia (WSL2), `git clone` + `./mini setup --demo` deja todo funcionando en menos de 10 minutos.
- Los dos minimarkets demo responden en sus subdominios con marcas distintas, y el marketplace en `hyper.localhost:8020`.
- Un pedido online genera un correo visible en Mailpit, enviado por el servicio `cola`.
- `./mini test` corre contra PostgreSQL (no SQLite); el CI de GitHub Actions usa servicios equivalentes.
- Levantar MiniMarket no afecta los contenedores, puertos ni volúmenes de las otras apps.
