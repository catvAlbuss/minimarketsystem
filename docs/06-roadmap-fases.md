# 06 — Roadmap por fases

> Estado: En revisión · Actualizado: 2026-11-27
> Cada fase termina en una rama mergeable con `./mini check` en verde. No se empieza una fase con la anterior a medias.

## Fase 0 — Saneamiento y herramientas ✅ (cerrada 2026-11-27)

- [x] Ordenar y commitear el trabajo pendiente de la rama `emes`.
- [x] Pest instalado y suite sobre PostgreSQL: 169 tests al cierre.
- [x] Hallazgos de la [auditoría general](00-auditoria-estado-actual.md) y de la [auditoría de seguridad](12-fase-0-seguridad.md) corregidos en 6 bloques, cada uno con tests de regresión verificados por mutación.
- [x] POS: precios, totales y stock en el servidor; caja y web comparten inventario sin carreras.
- [x] Precio único con IGV incluido y la misma promoción en caja y online.
- [x] Permisos y alcance desde Spatie, Policies por recurso, alcance por sucursal que falla cerrado.
- [x] Laravel 13 + Inertia 3 + spatie/permission 7 + Pest 5.
- [x] Laravel Boost (guidelines, skills, MCP vía `./mini mcp`) y `CLAUDE.md`.
- [x] Subagentes en `.claude/agents` y skills de diseño en `.claude/skills` (ver [07](07-herramientas-ia-skills-agentes.md)).
- [x] `.gitattributes` con LF (ningún archivo con CRLF en el repositorio).
- [x] Traducciones completas al español.
- [ ] PHPStan (Larastan) — pasa a la Fase 1 junto con el CI.
- [ ] Verificación en navegador real (falta `libnspr4` en WSL: `sudo npx playwright install-deps chromium`).

**Criterio de cierre:** `./mini check` en verde y auditoría final del agente `secops` sin hallazgos críticos ni altos.

## Fase 1 — Docker + PostgreSQL + Redis *(se adelantó a la Fase 0 por decisión del negocio)*

- [x] `docker/dev`, `docker/postgres/initdb`, `compose.dev.yml`, CLI `./mini` (2026-11-27).
- [x] PostgreSQL 18 con roles `mini_owner` / `mini_app` / `mini_platform`; la app corre como `mini_app` (sin permiso de DDL).
- [x] Migraciones actuales y seeders corren en PostgreSQL (se neutralizó la migración exclusiva de MySQL).
- [x] Caché, sesiones y colas en Redis; worker con colas `sunat`, `mail`, `marketplace`, `default`; Mailpit recibe correos.
- [ ] Re-baseline del esquema ([02](02-modelo-de-datos.md) §5) — se hace junto con la Fase 2.
- [x] Imagen de producción (`docker/produccion`), `compose.prod.yml` e instalador para el VPS ✅ (2026-12-02, [15](15-despliegue-vps.md)).
- [ ] CI con servicios PostgreSQL y Redis (requiere Pest, Fase 0).

## Fase 2 — Núcleo multi-tenant

**2.1 Núcleo de tenancy ✅ (2026-11-27)**
- [x] `app/Tenancy` portado de MultiFarma (`TenantContext`, `TenantScope`, `BelongsToTenant`, `RowLevelSecurity`); tenant resuelto por dominio (`ResolveTenantFromHost`, antes que sesión y auth).
- [x] `tenants` y `tenant_domains`; `tenant_id` en 13 tablas con `DEFAULT app_current_tenant_id()`; unicidades por tenant; RLS forzado (también para `mini_owner`, así los tests corren bajo RLS).
- [x] Spatie teams: roles globales, asignaciones por tenant. Usuarios por tenant (mismo email en dos tiendas = dos cuentas).
- [x] Colas con tenant (payload + restauración en el worker); comando de expiración por tenant.
- [x] `CreateTenant` + `php artisan tenants:create`; dos tiendas demo (`bodega-demo`, `market-norte`).
- [x] 24 tests de aislamiento (SQL crudo, web, API pública, ids adivinados, hosts, sesiones, login, colas, comandos), verificados por mutación.
- [ ] Panel de plataforma (root global, `users.is_root`, conexión `mini_platform`) — Fase 3.

**2.2 Inventario y kardex ✅ (2026-11-27)**
- [x] `stock_movements` (kardex inmutable, por tenant con RLS y por sucursal, con saldo resultante y documento de origen); saldo inicial cargado para los productos existentes.
- [x] `App\Inventory\StockLedger`: único punto que modifica stock (bloqueo, saldo ≥ 0, movimiento). Lo usan caja, pedidos online, rechazo/expiración/borrado, alta y ajuste de productos y compras.
- [x] Las compras recibidas ahora suman stock (antes no sumaban nada), una sola vez; una compra recibida no se deshace ni se borra.
- [x] Pantalla Kardex con filtros, por sucursal (`view inventory`).
- [x] Invariante probada: el stock de cada producto es la suma de sus movimientos.
- **ADR-008 (decisión):** el producto sigue perteneciendo a una sucursal (vía categoría), así que el stock ya es por sucursal. El catálogo compartido entre sedes (`inventory_stocks` por sucursal) y las transferencias se implementan junto con el plan Multisede (Fase 3), sobre este mismo kardex.

**2.3 Capas ✅ (2026-11-27)**: Actions + FormRequests en ventas (POS y online), productos y compras; controladores delgados.

**2.4 Rendimiento (en curso, 2026-11-27)** — detalle y mediciones en [08 §7](08-rendimiento-y-escala.md#7-fase-24-qué-se-hizo-y-cuánto-mide)
- [x] Caja con búsqueda en el servidor y tope de 48 productos; escaneo por código exacto con índice; clientes por DNI/RUC.
- [x] `Products::search()` sin tildes ni comodines del usuario, compartido por caja, inventario y tienda.
- [x] Índices de claves foráneas y `products(tenant_id, name)`; tope en la lista de reposición de compras.
- [x] `catalog:generate` (5k/50k/200k, con kardex) y tests de consultas constantes.
- [x] **ADR-009:** sin índices de trigramas mientras RLS los impida; revisar al pasar de ~20 000 productos por tenant.
- [x] Selectores de productos con búsqueda remota (promociones, proveedores) y paginación de clientes, compras, kardex e historial.
- [x] Reportes y panel con rango de fechas; índices para 2 M de ventas; venta de N líneas en 3 consultas (`moveMany`).
- [x] Caché por tenant (`TenantCache`), Redis separado para la caché, ETag en el catálogo, proxy de confianza y cookie `__Host-`.
- [ ] `sales_daily`, ticket PDF en cola, miniaturas WebP, k6 de 20 cajas y job nocturno.

**Pendiente de la Fase 2**
- [x] Refactor a Actions + FormRequests + Policies: ventas, productos, compras (2.3).
- [x] Inventario por sucursal + kardex (2.2).
- [x] `DemoSeeder` y catálogo de rendimiento (`catalog:generate`).
- [ ] **Tests de aislamiento** ([01 §4](01-arquitectura-multitenant.md#4-tests-de-aislamiento-obligatorios)) y **presupuestos de rendimiento** ([08](08-rendimiento-y-escala.md)) en CI.

## Fase 3 — Plataforma, planes y suscripciones

**3.1 Panel de plataforma y suscripciones ✅ (2026-11-27)**
- [x] `admin.{dominio}` con usuarios propios (`platform_users`, guard `platform`): un usuario de una tienda no entra al panel y viceversa; las rutas de cada ámbito no existen en el otro. `php artisan platform:create-admin`.
- [x] Minimarkets: alta con dueño y prueba gratuita, suspensión, dominios propios, métricas por tienda (consultadas dentro del contexto de cada tienda, sin la conexión BYPASSRLS).
- [x] Acciones por tienda en la lista y en su ficha: editar nombre y vigencia, suspender y eliminar. Eliminar archiva (`tenants.deleted_at`): el dominio se apaga, los datos se conservan y se recupera desde «Eliminadas». Todo queda en la auditoría ✅ (2026-12-14).
- [x] Planes de docs/09 (precios hipótesis), suscripción con copia del plan, pagos manuales que extienden el periodo, cambio de plan que no permite bajar por debajo del uso actual.
- [x] Límites en el servidor: sucursales, usuarios del personal, tienda online y delivery (`App\Billing\Entitlements`).
- [x] Ciclo de vida: vence → gracia (sigue vendiendo, con aviso) → solo lectura (consulta sí, vender no) → el pago la reactiva. `subscriptions:enforce` cada hora. Sin suscripción = solo lectura (falla cerrado).
- [x] **3.2** Registro self-service en `negocios.{dominio}` ✅ (2026-11-27): plan, negocio y cuenta del dueño; subdominio verificado en vivo; CAPTCHA y límite por IP; prueba gratuita; correo de bienvenida; redirección al login de su tienda. El paso "marca" llega con la Fase 5.
- [ ] **3.3** Cobro automático con Culqi — **externo**: pendiente de las claves de la cuenta de Culqi.
- [x] 2FA (TOTP) para administradores de plataforma, con códigos no reutilizables y obligatorio en producción ✅.
- [x] "Entrar como" el dueño para soporte ✅: token de un solo uso (60 s), sesión de soporte en solo lectura con aviso, auditoría inmutable (`platform_audit_logs`).
- [x] **3.4 Multisede ✅ (2026-11-27)**: catálogo compartido entre sedes, stock por sucursal y transferencias (ADR-010, reemplaza a ADR-008).

**ADR-010 (decisión, 2026-11-27): catálogo compartido y stock por sucursal**
- **Contexto:** el producto pertenecía a una sucursal a través de su categoría (ADR-008). Una cadena con 3 locales repetía el mismo producto 3 veces, con códigos que chocaban, y no podía mover mercadería entre locales.
- **Decisión:**
  - **Catálogo:** productos y categorías son del minimarket. Nombre, código, precio y promoción del catálogo se comparten entre sedes; el precio por sede (`branch_product.price_override`) queda para más adelante.
  - **Stock:** vive en `inventory_stocks (branch_id, product_id, quantity)`, que es su **única fuente**; se eliminó `products.stock` para que no haya dos números que difieran.
  - **"Manejar" un producto:** una sucursal lo maneja si tiene su fila de stock, aunque esté en 0. Lo empieza a manejar al darlo de alta, al recibir una compra o al recibir una transferencia.
  - **Sucursal de cada operación:** es siempre la del usuario; un usuario global la elige (`operatingBranchId()`). Nunca se deduce de los productos. Las promociones tienen su propio `branch_id`.
  - **Kardex:** registra cada movimiento con su sucursal. El invariante es por sucursal: saldo = suma de sus movimientos.
  - **Transferencias:** se envían (sale del origen y queda en tránsito, `transfer_out`) y luego se reciben (entra al destino, `transfer_in`) o se anulan (vuelve al origen). La transición es atómica. Solo en planes con la función `transfers` (Multisede y Empresarial) y con el permiso `manage inventory`, que ahora también tiene logística.
- **Permisos del catálogo:**
  - Las categorías las edita y borra la administración general (usuarios globales).
  - Un producto lo edita el personal de una sucursal que lo maneja, y lo borra solo si es la única que lo maneja.
  - Riesgo aceptado mientras no exista el precio por sede: un administrador de sucursal cambia el precio de todo el catálogo.
- **Concurrencia:** las filas calientes son ahora las de `inventory_stocks`. Caja y tienda las bloquean en orden de producto con `FOR NO KEY UPDATE` (`lockBalances`), y el ledger mueve N productos en 4 consultas.

## Fase 4 — POS con código de barras + facturación electrónica

- [x] `product_barcodes` (unidad, pack, proveedor; GS1 validado), búsqueda cacheada por minimarket, `sales/scan`, lector USB en toda la caja, multiplicador `6*código` y cámara con `BarcodeDetector` nativo (Chrome/Edge) ✅ (2026-11-27). Pendiente: cámara en Safari/iOS con `@zxing/browser` (dependencia nueva, a aprobar), EAN de balanza, etiquetas, nueva pantalla de caja (Fase 5, diseño).
- [x] Turnos de caja: apertura con fondo, ventas asociadas al turno, cierre con arqueo por medio de pago y diferencia; un turno abierto por cajero; cierra el cajero o el admin de la sucursal ✅ (2026-11-27). Pendiente: hacer obligatorio el turno por configuración del minimarket, ticket de cierre.
- [ ] Series y correlativos por sucursal (`document_series`): van con la facturación electrónica.
- [ ] Facturación electrónica con tu API: contrato, cliente, ficha fiscal y cola `sunat` portados de MultiFarma ([11](11-facturacion-electronica.md)).
- [x] Consulta de DNI/RUC: padrón de SUNAT propio para RUC (gratis, carga nocturna) y DNI con la cuenta propia de cada minimarket (APIsPERU o json.pe), con consumo contado por mes; aviso de RUC de baja en caja y razón social en el carrito ✅ (2026-11-28, [11 §3](11-facturacion-electronica.md)).
- [x] **Conteo de inventario por escaneo** (`/inventory/counts`): pistola o cámara, «escaneo y escribo cuántos hay» o «cada escaneo suma 1», varias personas a la vez en el mismo conteo, alta rápida de códigos nuevos y aplicación al kardex sin descontar lo vendido mientras se contaba ✅ (2026-12-02, [04 §8](04-lector-codigo-barras.md)).
- [x] **Escaneo en Productos y catálogo colaborativo por EAN**: escanear abre la ficha o el alta con el código y el nombre sugerido (Open Food Facts o el nombre en que coinciden 2+ minimarkets), y la categoría se crea desde la ficha ✅ (2026-12-02, [04 §9](04-lector-codigo-barras.md)).
- [x] **Productos repetitivos**: «¿Es otro sabor de…?» con el producto parecido adivinado (mismo precio y stock), «Otro tamaño» copia los datos, sabores y empaques con nombre corto en la ficha, y mínimo de stock por producto en lugar del 5 fijo ✅ (2026-12-03, [04 §10](04-lector-codigo-barras.md)).
- [ ] Grupos con stock por sabor (alertas agrupadas, precio del grupo, selector de sabor en la tienda online), [04 §10](04-lector-codigo-barras.md).
- [x] **Venta por unidad y por paquete** (six pack, caja, paquete x20) con su propio precio; el stock sigue en unidades, «¿Cómo lo lleva?» en la caja y el ticket muestra el paquete ✅ (2026-12-07, [04 §11](04-lector-codigo-barras.md)).
- [x] Paquetes, etapa 2: compras por caja (3 cajas x24 = 72 u., costo por caja) y stock mostrado como «2 Caja + 5 u.» ✅ (2026-12-07, [04 §11](04-lector-codigo-barras.md)).
- [x] Paquetes, etapa 3: paquetes en la tienda online y bebidas alcohólicas (+18 online, horario del distrito y ley seca en caja y web) ✅ (2026-12-07, [04 §11–12](04-lector-codigo-barras.md)).
- [x] «Se cobra como» en la caja (six pack ⇄ unidad), **«Llegó mercadería»** con costo por unidad/paquete/total, avisos de costo con precio sugerido, historial de costos por lote y ticket automático en la ticketera ✅ (2026-12-08, [04 §14](04-lector-codigo-barras.md)).
- [x] Ficha con «¿Cómo lo vendes?» (unidad y paquetes con precio, costo y ganancia), «Tu inversión» en el tablero (invertido, ganado, en el almacén, por ganar) y filtro «Sin costo» ✅ (2026-12-08, [04 §15](04-lector-codigo-barras.md)).
- [ ] Venta por kilo (stock decimal, balanza) — preparado, ver [04 §14](04-lector-codigo-barras.md).
- [ ] Vincular en «Llegó mercadería» un código desconocido al producto del lote, y vencimiento por lote ([04 §13](04-lector-codigo-barras.md)).
- [x] Catálogo maestro por EAN (`global_products`) con Open Food Facts para sugerir nombre y foto ✅ (2026-12-02). Pendiente: que el catálogo crezca con los nombres que registran los minimarkets (con revisión), porque Open Food Facts cubre solo parte de los productos peruanos.
- [x] Alta de producto solo con nombre, código, precio y stock (categoría «General», sin descripción ni vencimiento obligatorios) ✅ (2026-12-02).

## Fase 5 — Branding y storefront por minimarket

- [x] Marca por minimarket (`App\Branding\Branding`): color con contraste WCAG asegurado, logo, portada, lema, WhatsApp y horario; CSS en el servidor sin parpadeo; pantalla con vista previa ✅ (2026-11-27). El nombre de la tienda se cambia en la misma pantalla ✅ (2026-12-14).
- [x] Pago dividido en caja (Yape/Plin/tarjeta + efectivo) con arqueo por medio ([04 §16](04-lector-codigo-barras.md)) ✅ (2026-12-14).
- [x] Tickets y caja sin desglose de IGV por ahora; se reactiva con `TICKET_SHOW_IGV=true` (`config/tickets.php`) ✅ (2026-12-14).
- [x] Dirección visual **"Letrero de ruta"** (PRODUCT.md, `.impeccable/surfaces`): Barlow alojada, riel asfalto con la marca, tintas de ruta por sede, amarillo "ahora", cifras de cartel, SweetAlert2 propio; menú por tarea, ancho completo y responsive ✅.
- [x] Inicio por rol: gerencia/administración (rentabilidad, sedes, caja, personal, gastos, proveedores), caja (turno como ruta del día) y logística ✅.
- [x] Rediseño de caja (POS por teclado y escáner, cobro con vuelto, arqueo con gastos), mercadería y compras, personas, historial, reportes, cuenta del cliente y la tienda online (portada con la marca, góndolas, checkout en 3 pasos, barra móvil, pago en línea con Culqi) ✅.
- [ ] Revisión visual en navegador (falta instalar las dependencias de Chromium en WSL: `sudo npx playwright install-deps chromium`) y DESIGN.md desde lo construido.
- [x] Compra sin cuenta: contacto obligatorio, sede elegida en el carrito, enlace de seguimiento `/pedido/{token}`, correo de confirmación, WhatsApp y llamada desde el pedido, y el cliente se queda en la tienda al iniciar sesión ✅ (2026-11-27, [13 §2.1](13-direccion-de-diseno.md)).
- [ ] Delivery por zonas, avisos por WhatsApp al cambiar el estado, correos con la marca del tenant, "crea tu cuenta" después de comprar.
- [ ] Dominio propio con verificación DNS y TLS bajo demanda.

## Fase 6 — Marketplace Hyper (MVP)

- [ ] Cuentas Hyper globales, "Mis tiendas", SSO entre `hyper.pe` y los subdominios (ADR-005).
- [ ] Modelo de lectura `marketplace_offers` alimentado por eventos ([10](10-marketplace-hyper.md)).
- [ ] Búsqueda y comparación por EAN y distancia; pedido a una tienda.
- [ ] Después: lista optimizada y carrito dividido entre 2 tiendas.

## Fase 7 — Producción

- [x] Producción en el VPS detrás del Nginx existente: `instalar-vps.sh` clona desde GitHub, `desplegar.sh` migra, comprueba `/up` y vuelve a la imagen anterior si falla; `respaldo.sh` diario ✅ (2026-12-02, [15](15-despliegue-vps.md)).
- [x] Modo tienda: la imagen de producción en una PC con Docker del local, con HTTPS propio en la IP de la red (`scripts/tienda/instalar.sh`) ✅ (2026-12-02, [15](15-despliegue-vps.md#modo-tienda-una-pc-con-docker-dentro-del-local)).
- [ ] Proxy de borde `hyper-edge`, entorno de staging y despliegue desde GitHub Actions con imagen en GHCR.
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
