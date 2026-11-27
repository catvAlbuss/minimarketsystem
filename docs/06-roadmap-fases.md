# 06 — Roadmap por fases

> Estado: En revisión · Actualizado: 2026-11-27
> Cada fase termina en una rama mergeable con `./mini check` en verde. No se empieza una fase con la anterior a medias.

## Fase 0 — Saneamiento y herramientas ✅ (cerrada 2026-11-27)

- [ ] Ordenar y commitear el trabajo pendiente de la rama `emes` (~30 archivos sin commit).
- [x] Instalar Pest y hacer pasar la suite existente (58 tests, PostgreSQL). — [ ] PHPStan (Larastan).
- [ ] Corregir los bugs críticos C1–C6 y altos A1–A3 de la [auditoría](00-auditoria-estado-actual.md), cada uno con su test.
- [ ] POS: precios y totales calculados en el servidor; stock con `lockForUpdate` y validación de stock suficiente.
- [x] Laravel 13 + Inertia 3 + spatie/permission 7 + Pest 5 (2026-11-27).
- [x] Laravel Boost instalado (guidelines, skills, MCP vía `./mini mcp`) y `CLAUDE.md` con las reglas del proyecto.
- [ ] Verificación en navegador real del cliente Inertia 3 (falta `libnspr4` en WSL para Playwright: `sudo npx playwright install-deps chromium`).
- [x] Subagentes en `.claude/agents` y skills de diseño en `.claude/skills` (ver [07](07-herramientas-ia-skills-agentes.md)).
- [ ] `.gitattributes` con LF y quitar `nota.txt`.

**Terminado cuando:** los tests y el lint pasan en CI y los 9 bugs tienen test de regresión.

## Fase 1 — Docker + PostgreSQL + Redis *(se adelantó a la Fase 0 por decisión del negocio)*

- [x] `docker/dev`, `docker/postgres/initdb`, `compose.dev.yml`, CLI `./mini` (2026-11-27).
- [x] PostgreSQL 18 con roles `mini_owner` / `mini_app` / `mini_platform`; la app corre como `mini_app` (sin permiso de DDL).
- [x] Migraciones actuales y seeders corren en PostgreSQL (se neutralizó la migración exclusiva de MySQL).
- [x] Caché, sesiones y colas en Redis; worker con colas `sunat`, `mail`, `marketplace`, `default`; Mailpit recibe correos.
- [ ] Re-baseline del esquema ([02](02-modelo-de-datos.md) §5) — se hace junto con la Fase 2.
- [ ] Imagen de producción (`docker/produccion`) y `compose.prod*.yml` — Fase 7.
- [ ] CI con servicios PostgreSQL y Redis (requiere Pest, Fase 0).

## Fase 2 — Núcleo multi-tenant

- [ ] Portar `app/Tenancy` de MultiFarma (ADR-002) y resolver el tenant por dominio.
- [ ] RLS en todas las tablas de tenant; roles `mini_owner`, `mini_app`, `mini_platform`.
- [ ] Spatie teams, `users.is_root`, plantilla de roles por tenant.
- [ ] Refactor a Actions + FormRequests + Policies: ventas, productos, compras.
- [ ] Inventario por sucursal + kardex.
- [ ] Seeders `DemoSeeder` y `PerformanceSeeder`.
- [ ] **Tests de aislamiento** ([01 §4](01-arquitectura-multitenant.md#4-tests-de-aislamiento-obligatorios)) y **presupuestos de rendimiento** ([08](08-rendimiento-y-escala.md)) en CI.

## Fase 3 — Plataforma, planes y suscripciones

- [ ] `admin.hyper.pe`: minimarkets, dominios, planes, suscripciones, métricas e impersonación auditada.
- [ ] Registro self-service en `negocios.hyper.pe` con wizard: negocio → marca → primer producto escaneado.
- [ ] Planes, add-ons, límites y `SubscriptionEntitlements` ([09](09-planes-y-monetizacion.md)); Culqi portado de MultiFarma; ciclo de gracia y suspensión.

## Fase 4 — POS con código de barras + facturación electrónica

- [ ] `product_barcodes`, lookup con caché, escáner USB y por cámara, nueva pantalla de caja ([04](04-lector-codigo-barras.md)).
- [ ] Cajas y cierre de caja, series por sucursal.
- [ ] Facturación electrónica con tu API: contrato, cliente, ficha fiscal y cola `sunat` portados de MultiFarma ([11](11-facturacion-electronica.md)).
- [ ] Consulta de DNI/RUC en caja (reemplaza el endpoint público inseguro).
- [ ] Catálogo maestro por EAN (`global_products`) para el alta rápida de productos.

## Fase 5 — Branding y storefront por minimarket

- [ ] `BrandingService`, pantallas de Apariencia y Portada con vista previa ([03](03-branding-por-tenant.md)).
- [ ] Rediseño del storefront como tema base parametrizable (agente `ux-ui-designer` + skills de diseño).
- [ ] Delivery por zonas, seguimiento del pedido, correos con la marca del tenant.
- [ ] Dominio propio con verificación DNS y TLS bajo demanda.

## Fase 6 — Marketplace Hyper (MVP)

- [ ] Cuentas Hyper globales, "Mis tiendas", SSO entre `hyper.pe` y los subdominios (ADR-005).
- [ ] Modelo de lectura `marketplace_offers` alimentado por eventos ([10](10-marketplace-hyper.md)).
- [ ] Búsqueda y comparación por EAN y distancia; pedido a una tienda.
- [ ] Después: lista optimizada y carrito dividido entre 2 tiendas.

## Fase 7 — Producción

- [ ] Proxy de borde `hyper-edge`, staging y producción en el VPS, despliegue desde GitHub Actions.
- [ ] Backups con restauración probada, Sentry, Pulse, alertas.
- [ ] Pruebas de carga con k6, revisión de seguridad completa (agente `secops` + `/security-review`).
- [ ] Runbook de incidentes.

## Más adelante

- Lista optimizada avanzada, recomendaciones, alertas de precio y calificaciones.
- Pago único en el marketplace con reparto entre tiendas.
- Marketplace B2B de abastecimiento con distribuidores.
- POS offline completo (PWA con sincronización).
- App para repartidores.

## Decisiones respondidas (2026-11-27)

| # | Pregunta | Respuesta |
|---|----------|-----------|
| 1 | Dominio base | **hyper** (falta confirmar la extensión: `.pe`, `.com.pe`…) |
| 2 | Datos reales a migrar | No, todo es de prueba → re-baseline. Requisito: rendimiento igual con 5 000+ productos ([08](08-rendimiento-y-escala.md)) |
| 3 | Cuenta del cliente | Una cuenta Hyper para varios minimarkets, con comparación y recomendaciones ([10](10-marketplace-hyper.md)) |
| 4 | Planes | Individual, con sedes, delivery, empresarial; mensual y anual ([09](09-planes-y-monetizacion.md)) |
| 5 | Hosting | VPS propio, cada app en su entorno Docker ([05](05-infraestructura-docker.md)) |
| 6 | Facturación SUNAT | Obligatoria, con tu API ([11](11-facturacion-electronica.md)) |

## Decisiones pendientes

1. Extensión del dominio (`hyper.pe`, `hyper.com.pe`, …) y proveedor de DNS (para el certificado comodín).
2. Precios de los planes, validados con bodegueros.
3. Documentación actualizada de la API de facturación y forma de alta de emisores ([11 §4](11-facturacion-electronica.md#4-pendiente-de-tu-lado-para-cerrar-la-integración)).
4. Modelo de comisión del marketplace.
