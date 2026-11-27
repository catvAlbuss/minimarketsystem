# 12 — Fase 0: auditoría de seguridad de punta a punta

> Estado: En revisión · Fecha: 2026-11-27
> Revisión de solo lectura sobre la rama `emes`: rutas, autorización, inyección SQL, fuga de datos e integridad.
> Complementa la [auditoría general](00-auditoria-estado-actual.md). Los hallazgos se ubican por archivo y método.

## Resumen

| Severidad | Cantidad | Temas |
|-----------|:---:|-------|
| Crítica | 2 + 4 conocidos | Usuarios demo con contraseña `password` necesarios en producción; debug activo; datos personales públicos por DNI; checkout que sobrescribe clientes; notificaciones a todos |
| Alta | 12 | Cliente que puede vender desde el POS con precios propios; contraseñas y cookies en logs; datos laborales del personal en el navegador; IDOR entre sucursales; borrados en cascada de ventas |
| Media | 13 | Rutas que dan error 500, validaciones faltantes, reportes sin filtro de sucursal, stock restaurado dos veces |
| Baja | 7 | Capturas de pago públicas, CORS abierto, verificación de email inactiva |
| **Inyección SQL** | **0** | Todos los `DB::raw` / `orderByRaw` / `selectRaw` son cadenas fijas y las búsquedas usan parámetros enlazados |

## Críticos

| # | Dónde | Problema | Corrección |
|---|-------|----------|------------|
| S-C1 | `UsersTableSeeder`, `StorefrontController::systemCashier` | El checkout necesita `systemcashier@minimarket.local`, así que el seeder debe correr en producción, y ese seeder crea `root@example.com` y otros con contraseña `password` | Separar el seeder: usuario de sistema con contraseña aleatoria y sin login; usuarios demo solo en `local` |
| S-C2 | `.env` | `APP_DEBUG=true`: cualquier error 500 muestra traza, SQL y datos de la petición | `APP_DEBUG=false` fuera de local; impedir el arranque en producción con debug activo |
| C4 | `StorefrontController::getCustomerByDni` | Público: devuelve email, teléfono y dirección por DNI | Quitarlo; en caja, consulta autenticada que devuelve solo el nombre |
| C5 | `StorefrontController::resolveCustomer` | `updateOrCreate` por DNI: un anónimo sobrescribe los datos de cualquier cliente | Solo crear si no existe; nunca actualizar desde la API pública |
| C6 | `StorefrontController::checkout` | Nombres de rol inexistentes → `catch` → notifica a `User::all()` | Notificar por permiso real (`confirm sales`) de la sucursal |
| C1 | `SaleController::show` | Filtra por `users.id` en vez de `customers.id` (no alcanzable hoy: ver S-H2) | `$user->customer?->id` |

## Altos

| # | Dónde | Problema | Corrección |
|---|-------|----------|------------|
| S-H1 | `RolesTableSeeder` (rol `cliente`) + `SaleController::store` | El rol cliente tiene `create sales`; el POS acepta `total` y precios del navegador, productos de cualquier sucursal y stock negativo | Quitar el permiso; FormRequest; recalcular precios en servidor con `lockForUpdate` y validar stock |
| S-H2 | `DashboardController` (bloque cliente) | Mismo error usuario/cliente, alcanzable por el cliente: ve pedidos de otra persona | Scope `forCustomerUser($user)` que no devuelve nada si no hay cliente vinculado |
| S-H3 | `with('user')` en ventas, compras y dashboard | Envía al navegador DNI, teléfono, dirección y datos de planilla del personal | `with('user:id,name')`; ampliar `User::$hidden`; API Resources |
| S-H4 | [UserController.php:84](../app/Http/Controllers/UserController.php#L84) | `Log::info($request->all())` guarda contraseñas en texto plano | Eliminar la línea |
| S-H5 | [ProviderController.php:51](../app/Http/Controllers/ProviderController.php#L51) | `info($request)` guarda la cookie de sesión en el log | Eliminar la línea |
| S-H6 | `HasBranchScope`, `UserController::index` | Usuario no global sin `branch_id` → sin filtro (falla abierto): ve todas las sucursales | Sin sucursal y no global ⇒ resultado vacío o 403 |
| S-H7 | `SaleController` (`print`, `update`, `destroy`, `confirm`, `approve`, `reject`, `ship`, `inTransit`, `deliver`) | Solo se comprueba el permiso, no la sucursal de la venta (IDOR) | `SalePolicy` + `$this->authorize()` en cada acción |
| S-H8 | `CreateNewUser` + migración `users` | El registro público no rellena columnas NOT NULL → error 500 en PostgreSQL | Decidir: desactivar registro o crear `cliente` + `Customer` vinculado correctamente |
| S-H9 | `UserController::store/update`, `FortifyServiceProvider` | Cambiar `role` no sincroniza Spatie; `state=inactive` no impide el login | `syncRoles()`; `Fortify::authenticateUsing()` que rechaza inactivos |
| S-H10 | FKs `cascade` en ventas y compras; `ProfileController::destroy` | Borrar usuario, cliente o producto **borra ventas** y compras; cualquier empleado puede borrar su cuenta | `restrictOnDelete()` + `SoftDeletes`; bloquear el autoborrado del personal |
| S-H11 | `PromotionController` | Sin chequeo de sucursal; `update`/`destroy` afectan a todas las promociones con el mismo nombre en todas las sucursales | `PromotionPolicy`; acotar por sucursal |
| S-H12 | `StorefrontController::checkout` + `throttle:api` | Un anónimo puede reservar todo el stock sin pagar (120 pedidos por minuto); la reserva nunca expira | Limitador `checkout` dedicado, tope de cantidad por línea y liberación programada de reservas |

## Medios

| # | Dónde | Problema | Corrección |
|---|-------|----------|------------|
| S-M1 | checkout público | Acepta `customer.id`: se cargan pedidos falsos en el historial de otro | Quitar `customer.id` de la API pública |
| S-M2 | `ProductsController::update` | Se puede mover un producto a una categoría de otra sucursal | `Rule::exists('categories','id')->where('id_branches', …)` |
| S-M3 | `BuyController::update/destroy`, `BuyDetailController::index` | Sin filtro de sucursal | `BuyPolicy` + scope |
| S-M4 | `BuyController` | `id_users` viene del request | `auth()->id()` |
| S-M5 | `SaleController::destroy/reject` | Stock restaurado dos veces, sin transacción ni bloqueo | Transacción + `lockForUpdate` + transición de estado condicional |
| S-M6 | `routes/web.php` | Orden de rutas: `/products/create`, `/users/create` caen en `show`; métodos inexistentes → 500 | Reordenar rutas o un `Route::resource` por controlador con middleware por método; quitar stubs |
| S-M7 | `DashboardController::index` | `Buy::where('state', …)`: la columna no existe → 500 para cajero y asistente | `payment_status` |
| S-M8 | `CustomerController::search` | GET que crea registros; documento sin validar; RUC de 11 dígitos en columna de 8 | Validar `^\d{8}$\|^\d{11}$`, `document_type`, POST |
| S-M9 | `DashboardController` (top products/combos/sellers) | Reportes sin filtro de sucursal; `staffPerformance` expone emails | Mismo scope que el resto |
| S-M10 | `SaleController::show` | `per_page` sin límite | `integer\|max:100` |
| S-M11 | checkout público | `delivery_distance` lo pone el cliente (delivery gratis con 0; 500 con valores grandes) | Calcular la distancia en el servidor o `max:50` |
| S-M12 | `StorefrontSalePending` (canal `database`) | **No existe la migración de la tabla `notifications`**: toda notificación de pedido online falla en la cola (verificado en Docker el 2026-11-27) | `php artisan make:notifications-table` (con `tenant_id` en la Fase 2) |
| S-M13 | `composer.json` | No hay runner de tests instalado (ni PHPUnit ni Pest): `./mini test` falla con `Class "SebastianBergmann\Environment\Console" not found` | Instalar `pestphp/pest` + `pest-plugin-laravel` |

## Bajos

- **S-L1** Capturas de pago en el disco `public`: se sirven sin autenticación → disco privado + ruta autorizada.
- **S-L2** `HandleInertiaRequests` comparte `$user->toArray()` en cada página → lista blanca de campos.
- **S-L3** `User` no implementa `MustVerifyEmail`: el middleware `verified` no hace nada.
- **S-L4** Contraseñas con `min:8` en `UserController` en lugar de `Password::defaults()`.
- **S-L5** Sin `config/cors.php`: `api/*` permite cualquier origen.
- **S-L6** `'ORDER-'.time()` choca con dos órdenes en el mismo segundo → `Str::ulid()`.
- **S-L7** `customer_lat`, `customer_lng` y `customer_address` faltan en `Sale::$fillable` y se pierden.

## Avance

| Bloque | Estado | Detalle |
|--------|--------|---------|
| 1. Higiene inmediata | ✅ 2026-11-27 | Pest 3 instalado (58 tests en verde sobre PostgreSQL); `SystemSeeder` seguro para producción + `DemoSeeder` solo local/testing; usuario técnico con contraseña aleatoria, inactivo y sin roles; una migración ya no crea usuarios; login rechaza usuarios inactivos; registro público desactivado; logs con contraseñas y cookies eliminados; dashboard del cajero corregido; tablas `notifications` y columnas `approved_at`/`shipped_at`/`delivered_at`; ubicación del cliente en `$fillable`; arranque bloqueado en producción con `APP_DEBUG=true`; dompdf y symfony/yaml actualizados (`composer audit` limpio); filtro `only_offers` del storefront arreglado (no funcionaba) |
| 2. Autorización | ✅ 2026-11-27 | `sales.branch_id` y `buys.branch_id` (rellenados desde los detalles); `User::scopedBranchId()` falla cerrado (403 sin sucursal) y `canAccessBranch()` como regla única; middleware `branch.assigned` en todo el panel; `SalePolicy`, `BuyPolicy`, `ProductsPolicy`, `PromotionPolicy`; promociones agrupadas por nombre **y sucursal**; categoría de producto acotada a la sucursal; compras con sucursal y usuario del servidor; el cliente pierde `create sales` y `view products`; la columna `role` ya no concede alcance global; **escalada de privilegios corregida**: nadie asigna ni edita roles de mayor jerarquía y el rol se sincroniza con Spatie; dashboard del cliente con sus propios pedidos (S-H2); reportes y analytics por sucursal y sin emails. 22 tests nuevos (81 en total), verificados con prueba de mutación |
| 3. Fuga de datos | ✅ 2026-11-27 | Usuario compartido por Inertia en lista blanca (id, nombre, email, sucursal, rol, permisos) y tipo TS alineado; relaciones del vendedor acotadas a `id, name, lastname` en ventas, compras, sucursales y portal del cliente; endpoint público `customer-by-dni` eliminado junto con su autocompletado en el storefront. Fuga nueva encontrada por los tests: `withCount()` antes de `get([...])` ignora la lista de columnas (agrega `users.*`) y el dashboard de root enviaba DNI y dirección de los vendedores; corregido con `select()` previo. Test que recorre 7 páginas y revisa el HTML completo |
| 4. Storefront público | ✅ 2026-11-27 | La API pública nunca modifica una ficha de cliente; el contacto y la dirección se guardan en el pedido (`contact_*`, `customer_address`); un DNI de cuenta registrada no recibe pedidos anónimos en su historial; `customer.id` ignorado; limitador `storefront-checkout` (5/min, 20/h por IP); tope de líneas y unidades; **cantidades agrupadas por producto** (antes dos líneas del mismo producto dejaban stock negativo); pedidos sin confirmar expiran y devuelven stock (`storefront:expire-pending`, cada 5 min, idempotente); distancia de delivery obligatoria y acotada con tarifa del servidor; capturas de pago en disco privado (solo JPG/PNG/WebP), servidas por ruta autorizada y borradas si el pedido falla; aviso solo al personal activo con `confirm sales` en esa sucursal. Configuración en `config/storefront.php`. 14 tests, verificados con mutación |
| 5. Integridad de ventas y stock | ✅ 2026-11-27 | POS con precios, totales y tarifa calculados en el servidor (ignora `price_unit`, `total`, `delivery_fee`), cantidades agrupadas, stock validado bajo `lockForUpdate` en el mismo orden que el checkout online (la caja y la web comparten inventario); el POS refresca el stock tras cada venta; transiciones de estado atómicas (`Sale::transitionTo`) que devuelven stock una sola vez (rechazar, expirar, borrar); total e IGV de una venta registrada ya no se editan; soft delete en usuarios, clientes, productos y proveedores, y FKs del historial en `RESTRICT` (antes borrar un usuario, cliente o producto borraba ventas); el personal no puede eliminar su propia cuenta. Además: traducciones completas al español (`lang/es`, con test de cobertura); antes los errores mostraban claves crudas como `validation.max.numeric`. 15 tests nuevos, verificados con mutación |
| 6. Rutas y cuentas | ✅ 2026-11-27 | Solo se registran las acciones que existen, con permiso por acción (`middlewareFor`); sin errores 500 por rutas stub; historial en `/sales/history`; `per_page` ≤ 100; búsqueda de clientes por `POST /customers/lookup` (CSRF, DNI/RUC validado, timeout, email no enrutable, `customers.dni` admite RUC); `MustVerifyEmail` real; `Password::defaults()` en el alta de personal; CORS restringido; órdenes de compra con ULID; middleware muerto eliminado. 23 tests |

**Decisión de negocio tomada (2026-11-27): precio único.** El precio al público incluye IGV y la promoción del producto se aplica igual en caja y online (`App\Support\Pricing`). El POS ya no suma 18 % encima: desglosa operación gravada e IGV incluido, igual que el ticket (que antes recalculaba el total sumando el IGV y podía no coincidir con lo cobrado).

**Pendientes del bloque 4 resueltos (2026-11-27):** distancia de delivery calculada en el servidor con la ubicación de la sucursal (`branches.lat/lng`) y la del cliente (Haversine × factor de calles), con la distancia indicada solo como respaldo cuando falta alguna ubicación; la tarifa la publica el servidor y el carrito la usa. CAPTCHA con Cloudflare Turnstile (`TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY`; sin claves queda desactivado; si Cloudflare no responde el pedido se acepta y queda en el log).

Pendientes detectados fuera de la auditoría: ~~2 errores de TypeScript previos~~ y ~~cierre de sesión de usuarios desactivados~~ (resueltos 2026-11-27). ~~Rutas `reports/*` sin páginas Vue~~ (resuelto 2026-11-27: 4 páginas, enlaces en el menú, tests que verifican que la página exista). El menú lateral pasó de armarse por rol a armarse por permisos de Spatie. ~~Borrado de categorías en cascada~~ (resuelto: no se borra una categoría con productos). ~~`.vite/` versionado~~ (resuelto).

## Auditoría de cierre (2026-11-27)

Revisión independiente del agente `secops` sobre el código final: **ningún crítico**; los 17 críticos y altos originales confirmados como corregidos. Encontró **1 alto** y 5 bajos, todos corregidos con tests:

| # | Hallazgo | Corrección |
|---|----------|------------|
| A1 (alto) | Un anónimo podía apartar todo el stock con pedidos grandes sin pagar y, como la caja comparte inventario, la tienda física no podía vender | Los pedidos online pendientes apartan como máximo el 50 % del inventario de cada producto (`STOREFRONT_MAX_PENDING_SHARE`); topes por pedido más bajos (30 líneas, 20 unidades); producción no arranca sin CAPTCHA salvo desactivación explícita |
| B1 | Proveedores enviaba el catálogo de todas las sucursales | Acotado a la sucursal, solo id y nombre |
| B2 | Pedidos anónimos cargados en la ficha de un cliente real | Todo DNI ya registrado va al cliente invitado |
| B3 | La API pública exponía el stock exacto | Disponibilidad (`in_stock` / `low` / `out`) y máximo por pedido |
| B4 | Capturas de pago de 5 MB que nunca se borraban | 2 MB; purga a los 30 días de expirado el pedido |
| B5 | Pedidos pagados por Yape/Plin expiraban a las 2 h | Con captura subida, 24 h |

**Verificación del cierre (mismo agente, commit 04d1bbb):** *"Fase 0 cerrada: sin críticos ni altos"*. Residuales corregidos después:

| # | Hallazgo | Corrección |
|---|----------|------------|
| M1 (medio) | Con una captura falsa, la reserva de 24 h permitía bloquear las ventas online un día (no la caja) | 24 h solo con captura **y** número de operación; tope de unidades pendientes por IP (`STOREFRONT_MAX_PENDING_UNITS_PER_IP`, 60) |
| B3 residual | `max_quantity` revelaba el stock cuando era menor que el tope | Tope fijo por pedido, sin relación con el stock |
| B7 | La purga de capturas se saltaba filas y no limpiaba el disco público | `lazyById()` y borrado en ambos discos |
| B6 | Con stock 1, la última unidad se puede reservar online | **Aceptado como decisión de negocio**: vender online la última unidad; acotado por CAPTCHA, límite por IP y expiración |

**Estado: Fase 0 cerrada.** `./mini check` en verde (176 tests).

## Plan de corrección

Cada bloque va en su propio commit, con un test de Pest que demuestra el fallo antes y el arreglo después.

1. **Higiene inmediata**: Pest (S-M13), tabla `notifications` (S-M12), S-H4, S-H5, S-M7, S-L7, S-C2 (documentar) y la separación del seeder (S-C1).
2. **Autorización**: `SalePolicy`, `PromotionPolicy`, `BuyPolicy`, `ProductPolicy`; scope de sucursal que falla cerrado (S-H6, S-H7, S-H11, S-M2, S-M3, S-M9); quitar `create sales` al cliente (S-H1).
3. **Fuga de datos**: proyecciones `user:id,name`, `$hidden`, lista blanca en Inertia (S-H3, S-L2); eliminar `customer-by-dni` (C4).
4. **Storefront público**: sin sobrescritura de clientes ni `customer.id` (C5, S-M1), limitador `checkout`, tope de cantidades y expiración de reservas (S-H12), distancia en servidor (S-M11), capturas privadas (S-L1), notificaciones (C6).
5. **Integridad de ventas y stock**: `store` con precios del servidor y `lockForUpdate` (S-H1), `reject`/`destroy` en transacción (S-M5), FKs `restrict` + `SoftDeletes` (S-H10).
6. **Rutas y cuentas**: orden de rutas y stubs (S-M6), validaciones (S-M8, S-M10), `syncRoles` + login de inactivos (S-H9), registro (S-H8), `MustVerifyEmail` (S-L3), CORS (S-L5).

**Terminado cuando:** cada hallazgo tiene test de regresión, `./mini check` pasa en verde y el agente `secops` no encuentra hallazgos críticos ni altos.

## Decisión tomada (2026-11-27)

**Registro público (`/register`)**: se **desactiva** hasta tener las cuentas Hyper de la Fase 6, porque la cuenta de cliente va a cambiar con el marketplace (S-H8).
