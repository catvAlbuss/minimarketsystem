# 01 — Arquitectura multi-tenant

> Estado: En revisión · Actualizado: 2026-11-27 (respuestas del negocio incorporadas)

## 1. Objetivo

Un único despliegue, **Hyper MiniMarket**, que sirve a N minimarkets (tenants) y a sus clientes:

- Cada minimarket tiene su dominio (`bodegarosita.hyper.pe` o dominio propio), su marca (logo, portada, colores, ver [03](03-branding-por-tenant.md)), sus sucursales si su plan lo permite, y su POS con lector de código de barras ([04](04-lector-codigo-barras.md)).
- Los datos de cada minimarket están **totalmente aislados** de los demás.
- Los clientes finales tienen **una cuenta Hyper** con la que compran en varios minimarkets y comparan precios entre ellos (marketplace, [10](10-marketplace-hyper.md)).
- Cada minimarket emite boletas y facturas electrónicas con la API de facturación propia ([11](11-facturacion-electronica.md)).

> En estos documentos se usa `hyper.pe` como **ejemplo**: el dominio base es "hyper", falta confirmar la extensión (`.pe`, `.com.pe`, `.app`…).

Jerarquía:

```
Plataforma Hyper (root / soporte)        ── planes, suscripciones, dominios, marketplace
 ├── Tenant (minimarket)                 ── marca, ficha fiscal, settings, roles
 │    └── Sucursal (branch)              ── stock, cajas, series de comprobantes, zona de delivery
 │         └── Personal / Ventas / Inventario
 └── Cuenta de cliente Hyper (global)    ── se vincula a N tenants al comprar o seguir una tienda
```

## 2. Decisiones (ADRs)

### ADR-001 — Base de datos única con `tenant_id` + Row Level Security

**Contexto.** Muchos tenants pequeños con el mismo esquema y volumen bajo a medio cada uno.

**Decisión.** Una BD PostgreSQL compartida. Toda tabla de negocio tiene `tenant_id` (NOT NULL, FK, primera columna de los índices compuestos). Doble barrera:

1. **Aplicación**: trait `BelongsToTenant` con *global scope* y asignación automática de `tenant_id` al crear, **siempre desde el contexto del servidor**, nunca desde el request.
2. **Base de datos**: RLS con `FORCE ROW LEVEL SECURITY` y la política `tenant_id = app_current_tenant_id()`. Sin tenant fijado, la app no ve ninguna fila (falla cerrado).

Roles de PostgreSQL:

| Rol | Uso |
|-----|-----|
| `mini_owner` | dueño del esquema; solo migraciones |
| `mini_app` | conexión normal de la app; sujeto a RLS |
| `mini_platform` | `BYPASSRLS`; solo comandos y pantallas de plataforma (root), nunca en rutas de tenant |

**Consecuencias.** Migraciones únicas, backups simples, costo bajo. RLS cubre los olvidos del código (`DB::table`, SQL crudo). Un tenant muy grande puede moverse después a una BD dedicada.

### ADR-002 — Reutilizar la capa de tenancy de MultiFarma

**Contexto.** `~/hyper/apps/multifarma` ya implementa y prueba (más de 260 tests) esta misma arquitectura: `TenantContext` (instancia *scoped* que se reinicia por petición/job y sincroniza `set_config` con PostgreSQL, con `run()` para jobs y comandos), `TeamScope`, `BelongsToTeam`, `RowLevelSecurity::enable()` para migraciones, roles de BD `owner/app/platform` y su script de `initdb`.

**Decisión.** Portar esas piezas a `app/Tenancy/` renombrando *team* → *tenant*, con dos diferencias propias del minimarket:

| Pieza | MultiFarma | MiniMarket |
|-------|-----------|------------|
| Cómo se resuelve el tenant | membresía del usuario autenticado | **dominio de la petición** (`ResolveTenantFromHost`); además se comprueba que el usuario del personal pertenece a ese tenant |
| Clientes | no hay portal de clientes | cuentas Hyper globales + perfil por tenant (ADR-005) |

Complementos: prefijo `t{id}:` en caché, archivos bajo `tenants/{id}/`, jobs *tenant-aware*.

**Consecuencias.** No se reinventa lo que ya funciona. Cuando las dos apps estén estables, se extrae el código común a un paquete Composer privado (`hyper/saas-core`, ADR-007).

### ADR-003 — Dominios

| Host | Qué sirve |
|------|-----------|
| `hyper.pe` | **Marketplace** para consumidores: buscar productos, comparar tiendas, cuenta Hyper |
| `negocios.hyper.pe` | Landing comercial, planes y registro de nuevos minimarkets |
| `{tienda}.hyper.pe` | **Storefront** del minimarket; el personal entra en `{tienda}.hyper.pe/panel` |
| `{dominio-propio}` | Igual que el subdominio, para planes que lo incluyen; verificación DNS previa |
| `admin.hyper.pe` | Panel de plataforma (root/soporte) |

- **Slugs reservados**: `www`, `admin`, `api`, `app`, `panel`, `negocios`, `mail`, `soporte`, `status`, `cdn`, `static`, más los nombres de las otras apps Hyper (`multifarma`, …) si comparten el dominio.
- **Desarrollo**: `*.hyper.localhost` resuelve a 127.0.0.1 sin editar `/etc/hosts` → `http://bodega-demo.hyper.localhost:8020`.
- **Sesiones**:
  - Personal (guard `web`): cookie **solo del host**; una sesión de un tenant nunca vale en otro.
  - Cliente (guard `customer`): cookie `hyper_customer` en `.hyper.pe`, compartida entre el marketplace y los subdominios. En dominios propios, inicio de sesión con "Entrar con Hyper" (redirección con token firmado de un solo uso).

### ADR-004 — Roles con Spatie Permission en modo *teams*

- `config/permission.php`: `'teams' => true`, `team_foreign_key => 'tenant_id'`; el middleware de tenant llama a `setPermissionsTeamId()`.
- **Plataforma**: `users.is_root` (como en MultiFarma), no asignable desde formularios; se concede solo por comando de consola. Root no se convierte en un usuario de BD con `BYPASSRLS` para operar un tenant: entra en su contexto.
- **Roles de tenant** (plantilla copiada al crear el minimarket): `owner`, `admin`, `logistic`, `cashier`, `assistant`.
- Alcance por sucursal: `owner` y `admin` ven todas las sucursales; el resto solo las asignadas.
- Se elimina la columna `users.role`: la única fuente de verdad es Spatie, y todo chequeo pasa por Policies.

### ADR-005 — Cuenta de cliente Hyper global + perfil por minimarket *(cambia la versión anterior)*

**Contexto.** El negocio quiere que un cliente use una sola cuenta en varios minimarkets, compare precios y pida a los que le convengan, sin ir a preguntar a cada tienda.

**Decisión.**

- `customer_accounts` (tabla de plataforma, sin RLS): identidad global con email/teléfono, contraseña o código de acceso, DNI opcional, direcciones guardadas y consentimientos.
- `customers` (tabla de tenant, con RLS): el perfil del cliente **en ese minimarket** (historial, puntos, notas). Se crea la primera vez que compra o sigue la tienda, con `customer_account_id` opcional. Los clientes de caja sin cuenta siguen existiendo (DNI o "cliente varios").
- Un minimarket **solo** ve los datos de los clientes que le compraron o lo siguen; nunca la lista global.
- El personal (`users`) sigue siendo por tenant: una persona que trabaja en dos minimarkets tiene dos usuarios.

**Consecuencias.** Hace posible el marketplace sin romper el aislamiento: las lecturas entre tiendas pasan **solo** por un modelo de lectura público ([10](10-marketplace-hyper.md)).

### ADR-006 — Organización del código

```
app/
  Tenancy/            # ADR-002
  Actions/<Dominio>/  # casos de uso con handle(): Sales/CreatePosSale, Storefront/Checkout, ...
  Contracts/          # ElectronicInvoicingContract, IdentityLookupContract, PaymentGatewayContract
  Services/           # implementaciones: Invoicing/ApiSunatClient, Billing/CulqiClient, Marketplace/...
  Enums/              # SaleStatus, PaymentMethod, VoucherType, StockMovementType, PlanFeature
  Events/ Listeners/  # SaleCompleted → emitir comprobante, actualizar marketplace, enviar correo
  Http/Controllers/   # delgados: FormRequest → Policy → Action → Inertia/JSON
  Http/Requests/ Http/Resources/ Policies/ Models/
```

Reglas: precios, impuestos y totales **siempre en el servidor**; dinero en `decimal` (nunca float); stock en transacción con `lockForUpdate`; transiciones de estado de venta en un único lugar.

### ADR-007 — Código común entre las apps Hyper

- **Ahora**: portar de MultiFarma (tenancy, RLS, contrato y cliente de facturación, suscripciones y Culqi, comandos de root) y adaptarlo.
- **Después de la Fase 3**, con las dos apps estables: extraer a `~/hyper/core/packages/saas-core` (repositorio Composer `path` o privado) lo que tenga la misma forma en ambas apps.
- El frontend **no** se comparte: MultiFarma usa React y MiniMarket usa Vue.

## 3. Flujo de una petición

```
Request ─▶ ResolveTenantFromHost (host → tenant_domains) ─▶ 404 / suspendido / slug reservado
            │ TenantContext::set(tenant) → set_config('app.current_tenant_id')   (RLS)
            │ setPermissionsTeamId(tenant)                                        (Spatie)
            │ prefijo de caché, disco de archivos, marca para Inertia
            ▼
         auth (guard web del host o guard customer) ─▶ Policy ─▶ Action ─▶ Eloquent (scope) ─▶ PostgreSQL (RLS)
```

## 4. Tests de aislamiento obligatorios

- Con 2 tenants con datos: autenticado en A, ningún endpoint (web, API del storefront, PDF, exportaciones) devuelve datos de B.
- `DB::table('products')->get()` sin scope solo devuelve filas del tenant activo; sin tenant, ninguna.
- Un job encolado en A se procesa con el contexto de A.
- La misma clave de caché en A y B no colisiona.
- La sesión del personal de A no es válida en el host de B.
- Una cuenta Hyper ve en A solo sus pedidos de A; A no puede listar clientes que nunca le compraron.

## 5. Riesgos

| Riesgo | Mitigación |
|--------|-----------|
| Fuga de datos entre tenants | Doble barrera (scope + RLS), tests de aislamiento en CI, agente `secops` en cada fase |
| Un tenant satura a los demás | Rate limiting por tenant en Redis, índices con `tenant_id` primero, límites del plan |
| Migraciones lentas con muchos datos | Migraciones *zero-downtime*: columna nullable → relleno → restricción |
| Dominio propio mal configurado | Verificación DNS antes de activar; el subdominio sigue funcionando |
