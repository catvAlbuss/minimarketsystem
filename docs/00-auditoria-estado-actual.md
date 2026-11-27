# 00 — Auditoría del estado actual

> Estado: Borrador · Fecha: 2026-11-27 · Rama revisada: `emes` (con cambios sin commitear)

## 1. Stack actual

| Capa | Tecnología |
|------|-----------|
| Backend | Laravel 12, PHP ^8.2 (local 8.3), Fortify (auth + 2FA), Spatie Permission, DomPDF, Wayfinder |
| Frontend | Inertia v2 + Vue 3.5 + TypeScript, Tailwind v4, shadcn-vue (reka-ui), Chart.js, SweetAlert2 |
| BD | `.env` apunta a MySQL; `.env.example` a SQLite |
| Colas / caché / sesión | driver `database` |
| Mail | driver `log` |
| CI | GitHub Actions: `lint.yml`, `tests.yml` |
| Dev tooling | Laravel Boost (instalado, **sin configurar**), Pint, ESLint, Prettier |

## 2. Dominio funcional existente

- **Sucursales** (`branches`), **categorías** (pertenecen a sucursal), **productos** (pertenecen a categoría → la sucursal se infiere por la categoría).
- **Ventas** POS y **ventas online** (storefront) con flujo de estados: `pending_activation → processing → shipped → in_transit → delivered` / `rejected`.
- **Compras** a proveedores, **promociones** (agrupadas por `name_promotion`), **clientes**, **personal** (users con datos laborales: AFP/ONP, EsSalud…).
- **Storefront público** vía `routes/api.php` (`/api/storefront/*`) con checkout, captura de pago (Yape/Plin) y delivery por distancia.
- **Portal cliente**: mis pedidos, mis comprobantes, mis entregas.
- **Reportes/analytics** en `DashboardController`.
- Roles: `root, managment, administrator_general, logistic_general, administrator, logistic, cashier, asistente, cliente`. Los tres primeros son "globales" (ven todas las sucursales).

## 3. Hallazgos — bugs y riesgos (priorizados)

### Críticos (seguridad / integridad de datos)

| # | Ubicación | Problema | Impacto |
|---|-----------|----------|---------|
| C1 | [SaleController.php:170](../app/Http/Controllers/SaleController.php#L170) | El cliente filtra ventas con `id_customers = $user->id` (id de *user*, no de *customer*) | Un cliente puede ver pedidos de otro cliente cuyo `customers.id` coincida con su `users.id` |
| C2 | [SaleController.php:72-130](../app/Http/Controllers/SaleController.php#L72-L130) | El POS confía en `total` y `items.*.total` enviados por el navegador; el stock se descuenta sin `lockForUpdate` ni validación de stock suficiente | Precios manipulables, stock negativo, condiciones de carrera entre cajas |
| C3 | [SaleController.php:136](../app/Http/Controllers/SaleController.php#L136) | `Sale::latest()->first()` para devolver la venta creada | Con dos cajas simultáneas devuelve la venta equivocada |
| C4 | [StorefrontController.php:171](../app/Http/Controllers/StorefrontController.php#L171) | Endpoint público `customer-by-dni` devuelve email, teléfono y dirección | Enumeración de DNIs → fuga de datos personales (Ley 29733) |
| C5 | [StorefrontController.php:452](../app/Http/Controllers/StorefrontController.php#L452) | Checkout público hace `updateOrCreate` por DNI | Cualquiera puede sobrescribir nombre/email/dirección de un cliente existente |
| C6 | [StorefrontController.php:364-373](../app/Http/Controllers/StorefrontController.php#L364-L373) | Usa nombres de rol inexistentes (`'Administrador General'`…) → cae al *fallback* `User::all()` | Notifica a **todos** los usuarios (incluidos clientes). En multi-tenant sería fuga entre negocios |

### Altos (lógica de negocio)

| # | Ubicación | Problema |
|---|-----------|----------|
| A1 | [SaleController.php:310](../app/Http/Controllers/SaleController.php#L310), [:343](../app/Http/Controllers/SaleController.php#L343) | Escribe `shipped_at` / `delivered_at`, columnas que no existen ni están en `$fillable` → se descartan en silencio |
| A2 | `SaleController::destroy`, `reject` | Restauran stock fuera de transacción; `reject` puede ejecutarse dos veces en paralelo |
| A3 | [RedirectIfCashier.php:21](../app/Http/Middleware/RedirectIfCashier.php#L21) | Compara con `'cajero'` pero el rol es `'cashier'` → el middleware nunca actúa |
| A4 | `users.role` (enum) + Spatie roles | Dos fuentes de verdad del rol; el código mezcla `$user->role === ...` y `hasRole()` |
| A5 | `voucher_number` = `VNT-uniqid()` / `WS-fecha-random` | No es correlativo por serie; incompatible con comprobantes electrónicos SUNAT |
| A6 | IGV `0.18` y delivery `S/ 0.50/km` hardcodeados | Deben ser configuración por tenant / sucursal |

### Modelo de datos

- **Stock global por producto**; la sucursal se deduce vía `categoría`. No permite el mismo producto en varias sucursales con stock distinto ni trazabilidad (no hay kardex / movimientos).
- `providers.id_products`: un proveedor pertenece a **un** producto (debería ser N:M).
- Unicidades globales que romperán multi-tenant: `products.code`, `customers.dni`, `customers.email`, `sales.voucher_number`, `buys.voucher_number`.
- `users.dni` y `users.phone` como `integer` (pierde ceros a la izquierda).
- Convención de FKs mezclada (`id_categories` vs `branch_id`), modelo `Products` en plural.
- No hay campo de **código de barras** (solo `code`).

### Portabilidad a PostgreSQL

- [2026_03_02_000000_update_users_role_enum.php](../database/migrations/2026_03_02_000000_update_users_role_enum.php) usa `ALTER TABLE ... MODIFY ... ENUM` (sintaxis MySQL) → falla en PostgreSQL.
- `like` es case-sensitive en PostgreSQL → las búsquedas deben usar `ilike` o índices `pg_trgm`.
- `DB::raw('DATE(created_at)')` funciona en ambos, pero conviene revisar cada `orderByRaw` / `selectRaw`.
- La migración `add_branch_id_to_categories` crea usuarios y sucursales con datos → mover a seeders.

### Calidad / tooling

- `tests/Pest.php` existe pero `pestphp/pest` no está en `composer.json` → verificar que la suite corra.
- Controladores gordos (Sale 473 líneas, Storefront 487) sin Form Requests, Policies ni capa de servicios/acciones.
- Páginas Vue grandes (`providers/index.vue` 1174 líneas, `users/index.vue` 816) → extraer componentes.
- Sin `CLAUDE.md` ni guidelines de Boost para agentes de IA.
- `nota.txt` suelto en la raíz; finales de línea CRLF/LF mezclados (añadir `.gitattributes` con `* text=auto eol=lf`).

## 4. Qué se conserva

- Stack Laravel + Inertia + Vue + shadcn-vue: adecuado para el SaaS, no se cambia.
- Concepto de sucursal y `HasBranchScope` → evoluciona a un scope por **tenant + sucursal**.
- Spatie Permission → se activa el modo **teams** (team = tenant).
- Flujo de estados de venta online y storefront por API.

## 5. Recomendación

Antes de multi-tenant, ejecutar la **Fase 0 — Saneamiento** del [roadmap](06-roadmap-fases.md): corregir C1–C6 y A1–A3, tener tests verdes y migraciones compatibles con PostgreSQL. Construir tenancy sobre una base con bugs de aislamiento (C1, C6) multiplicaría el daño.
