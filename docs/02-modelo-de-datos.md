# 02 — Modelo de datos objetivo (PostgreSQL)

> Estado: En revisión · Actualizado: 2026-11-27

## 1. Convenciones

- PostgreSQL 18 (la misma versión mayor que MultiFarma). PK `bigint` (`$table->id()`); `ulid` público solo donde se expone en URLs (pedidos online).
- FKs con la convención de Laravel (`tenant_id`, `branch_id`, `product_id`); se abandonan `id_categories`, `id_branches`, etc. Modelos en singular (`Product`).
- Dinero en `numeric(12,2)`; cantidades en `numeric(12,3)` (productos a granel o por peso).
- Estados como `string` + Enum de PHP (no `ENUM` de BD).
- Toda tabla de tenant tiene `tenant_id NOT NULL` + `RowLevelSecurity::enable()`, y sus índices compuestos empiezan por `tenant_id`.
- `softDeletes` en catálogo, clientes y personal (las ventas referencian productos históricos).
- Extensiones `pg_trgm` y `unaccent` (búsqueda), creadas en `docker/postgres/initdb`.
- Metas de rendimiento con catálogos grandes: ver [08](08-rendimiento-y-escala.md).

## 2. Tablas de plataforma (sin `tenant_id`, sin RLS)

```
tenants              id, slug (unique), name, status [trial|active|past_due|suspended|cancelled],
                     timezone (America/Lima), currency (PEN), marketplace_opt_in bool, timestamps
tenant_domains       id, tenant_id, domain (unique), is_primary, verified_at, verification_token
plans                id, code, name, billing_cycle [monthly|annual], price_cents, currency,
                     limits jsonb, features jsonb, is_public, is_active, culqi_plan_id          (ver 09)
subscriptions        id, tenant_id (unique), plan_id, status, price_cents (copia), limits/features (copia),
                     current_period_end, grace_ends_at, provider [manual|culqi], provider_ref
subscription_addons  id, subscription_id, addon_code, quantity, price_cents
usage_counters       tenant_id, metric (e_documents, orders, users, branches), period, value

customer_accounts    id, email (unique), phone (unique), password?, name, document_number?, verified_at
customer_addresses   id, customer_account_id, label, address, lat, lng, reference
customer_consents    id, customer_account_id, purpose, granted_at, revoked_at

global_products      id, gtin (unique), name, brand, size, image, category_hint    (catálogo maestro por EAN)
marketplace_offers   id, tenant_id, branch_id, global_product_id, product_ref, name, price, promo_price,
                     in_stock bool, updated_at       (modelo de lectura público, ver 10)
marketplace_stores   tenant_id, branch_id, name, slug, logo, lat, lng, delivery_radius_km,
                     rating, is_listed                (datos públicos de cada sucursal)
```

`users.is_root` marca a los usuarios de plataforma (ADR-004).

## 3. Tablas de tenant (con `tenant_id` + RLS)

```
tenant_settings      tenant_id (PK), branding jsonb, business jsonb, storefront jsonb, pos jsonb, mail jsonb
company_billing_settings  ficha fiscal: RUC, razón social, SOL, certificado, token de la API (cifrados)  (ver 11)

branches             tenant_id, code, name, address, ubigeo, lat, lng, phone, opening_time, closing_time,
                     sunat_establishment_code, is_default, is_active
users                tenant_id, name, last_name, document_number (string), phone (string), email, password,
                     is_active   — unique(tenant_id, email)
branch_user          branch_id, user_id                (sucursales asignadas)
employee_profiles    user_id, affiliate, insured, work_modality, entry_date, ...   (datos laborales aparte)

categories           tenant_id, parent_id?, name, slug, image, sort, is_active   (catálogo del tenant, no por sucursal)
products             tenant_id, category_id, global_product_id?, sku (unique por tenant), name, description,
                     image, unit [unit|kg|lt], cost_price, sale_price, wholesale_price, tax_affectation,
                     track_stock, min_stock, is_active, softDeletes
product_barcodes     tenant_id, product_id, barcode, type, units_per_pack — unique(tenant_id, barcode)
branch_product       tenant_id, branch_id, product_id, price_override?, is_available

inventory_stocks     tenant_id, branch_id, product_id, quantity (≥ 0) — unique(branch_id, product_id)   ✅ ADR-010: única fuente del stock
stock_movements      tenant_id, branch_id, product_id, type, quantity (±), unit_cost, reference (morph),
                     user_id, created_at              (kardex inmutable)
stock_transfers      tenant_id, code, from_branch_id, to_branch_id, status [sent|received|cancelled], sent/received/cancelled by+at   ✅
stock_transfer_items tenant_id, stock_transfer_id, product_id, quantity — unique(stock_transfer_id, product_id)   ✅ (solo planes con sedes)
product_batches      tenant_id, branch_id, product_id, lot, expires_at, quantity   (vencimientos)

customers            tenant_id, customer_account_id?, document_type, document_number, name, last_name,
                     email, phone, address, points, followed_at
                     — unique(tenant_id, document_type, document_number)
providers            tenant_id, ruc, company_name, contact, phone, email, address, type
product_provider     tenant_id, product_id, provider_id, provider_sku, last_cost      (N:M)

cash_registers       tenant_id, branch_id, name
cash_sessions        tenant_id, cash_register_id, user_id, opened_at, opening_amount, closed_at, counted, expected
document_series      tenant_id, branch_id, voucher_type [ticket|boleta|factura|nota_credito], series, next_number
sales                tenant_id, branch_id, public_id (ulid), channel [pos|storefront|marketplace],
                     customer_id?, user_id?, cash_session_id?, marketplace_order_id?,
                     voucher_type, series, number — unique(tenant_id, series, number)
                     subtotal, tax, discount, delivery_fee, total, status, payment_status,
                     delivery_type, delivery_address, lat, lng, distance_km,
                     approved_at, shipped_at, delivered_at, cancelled_at
sale_items           tenant_id, sale_id, product_id, description, barcode (copias), quantity, unit_price,
                     discount, tax, total
payments             tenant_id, sale_id, method, amount, operation_number, capture_path, verified_by, verified_at
electronic_documents tenant_id, sale_id, type, series, number, status [pending|registered|accepted|rejected|observed],
                     remote_id, hash, sunat_code, sunat_description, attempts, last_error   (ver 11)

purchases / purchase_items   compras a proveedores; al recibirlas generan stock_movements
promotions / promotion_items tipo [percent|fixed|bundle], vigencia, productos
delivery_zones       tenant_id, branch_id, base_fee, fee_per_km, max_km, min_order
```

`notifications` y las tablas de Spatie llevan `tenant_id`. Colas, caché y sesiones van a Redis.

## 4. Pedido del marketplace dividido entre tiendas

```
marketplace_orders   id, public_id, customer_account_id, status, created_at     (plataforma)
  └── sales (una por cada minimarket, channel = marketplace, marketplace_order_id)  (tenant, RLS)
```

Cada `sale` se crea dentro de `TenantContext::run($tenant)`; la orden de plataforma solo guarda la agrupación y el estado general.

## 5. Migración desde el esquema actual

El negocio confirmó que **no hay datos reales**: todo son datos de prueba. Por eso:

1. Etiquetar el estado actual (`git tag v0-single-tenant`).
2. Reemplazar las migraciones por un esquema nuevo, limpio y pensado para PostgreSQL desde el inicio, según este documento.
3. **No** se escribe importador de datos.
4. Seeders con factories:
   - `DemoSeeder`: 2 minimarkets (`bodega-demo`, `market-norte`) con marcas distintas, 2 sucursales y productos que comparten EAN (para probar el marketplace).
   - `PerformanceSeeder --products=5000|50000|200000`: catálogos grandes para las pruebas de rendimiento ([08](08-rendimiento-y-escala.md)).
