# 08 — Rendimiento y escala

> Estado: En curso (Fase 2.4: caja, búsqueda e índices hechos) · Fecha: 2026-11-27
> Requisito del negocio: con **más de 5 000 productos** el sistema debe responder igual que con 10.

## 1. Principio

El tiempo de respuesta no debe depender del tamaño del catálogo. Nunca se carga "todo": se pagina, se indexa y se cachea. Las pruebas se hacen con 5 000, 50 000 y 200 000 productos por tenant, no solo con 5 000.

## 2. Problemas actuales que lo impiden

| Ubicación | Problema | Con 5 000+ productos |
|-----------|----------|----------------------|
| [SaleController.php](../app/Http/Controllers/SaleController.php) `index` | Carga **todos** los productos con `->get()`, más `Customer::all()` y `User::all()`, en las props de Inertia | Varios MB de JSON en cada carga del POS; el navegador se congela |
| Búsquedas con `like '%texto%'` | Sin índice: recorre toda la tabla | Lineal con el tamaño del catálogo |
| `whereHas('category', ...)` para filtrar por sucursal | Subconsulta correlacionada en cada listado | Empeora con el volumen |
| Páginas Vue que filtran en el cliente (`products.filter(...)`) | Mantienen miles de nodos en memoria | Escritura con retardo |
| Imágenes de producto originales | Sin miniaturas | Grillas pesadas en celulares |

## 3. Metas (presupuestos de rendimiento)

| Operación | Meta (p95, servidor) | Con |
|-----------|----------------------|-----|
| Lookup por código de barras | < 30 ms | 200k productos |
| Búsqueda por nombre en POS / storefront | < 80 ms | 200k productos |
| Listado paginado de productos (panel) | < 150 ms | 200k productos |
| Confirmar venta en caja (10 ítems) | < 250 ms | 20 cajas simultáneas |
| Carga inicial del POS | < 1,5 s, payload < 300 KB | cualquier tamaño |
| Página del storefront | LCP < 2,5 s en 4G | cualquier tamaño |
| Consultas SQL por petición | ≤ 15, sin N+1 | — |

## 4. Técnicas

**Base de datos**
- Índices compuestos con `tenant_id` primero: `(tenant_id, category_id, is_active)`, `(tenant_id, sku)`, `(tenant_id, barcode)`.
- Búsqueda: `ilike` sobre `app_unaccent(name)` (función `IMMUTABLE`), sin índice de trigramas por RLS: ver ADR-009 en §7.
- Stock por sucursal en `inventory_stocks` (unión directa, sin `whereHas` en cadena).
- Paginación por cursor (`cursorPaginate`) en listas infinitas; `paginate` con `count` cacheado en el panel.
- `select` solo de las columnas necesarias; `Model::preventLazyLoading()` en desarrollo y tests.

**Backend**
- Caché Redis por tenant con claves versionadas (`t{id}:catalog:v{n}:...`); al editar se sube la versión en lugar de borrar claves.
- Inertia: props diferidas o parciales para datos pesados; el POS no recibe el catálogo en las props.
- API del storefront con `ETag` / `Cache-Control` para respuestas públicas.
- Miniaturas WebP (200 y 600 px) generadas en cola al subir una imagen.

**Frontend**
- POS: catálogo de la sucursal sincronizado en IndexedDB **por diferencias** (`updated_at > última sincronización`) → búsqueda local instantánea, también con internet lento.
- Listas largas virtualizadas (`useVirtualList` de VueUse o TanStack Virtual); búsqueda con debounce de 200 ms; imágenes con `loading="lazy"`.
- División de código por página (Vite) y escáner por cámara cargado solo al abrirlo.

## 5. Cómo se verifica (no es opcional)

1. `./mini artisan catalog:generate {slug} --products=200000` en un tenant y 10 tenants con 5 000 cada uno (solo local/testing; registra el saldo inicial en el kardex).
2. Tests de Pest con presupuesto de consultas: `expect(DB::getQueryLog())->toHaveCount(<=15)` en las rutas críticas.
3. `EXPLAIN (ANALYZE, BUFFERS)` de las consultas críticas revisado por el agente `dba-postgresql`: ningún `Seq Scan` sobre `products` en el camino caliente.
4. Pruebas de carga con **k6** (contenedor en `compose.dev.yml`, perfil `carga`): 20 cajas vendiendo y 200 usuarios navegando el storefront.
5. CI: un job nocturno corre el escenario de 50k productos y falla si se supera algún presupuesto.

## 6. Criterio de aceptación

Las metas de §3 se cumplen con 200 000 productos, y los tiempos con 10 y con 200 000 productos no difieren en más de un 20 %.

## 7. Fase 2.4: qué se hizo y cuánto mide

**Cambios**
- Caja (`SaleController@index`): filtra en el servidor por búsqueda, sucursal y categoría, y envía como máximo `POS_RESULTS` (48) productos con solo sus columnas. Antes enviaba el catálogo completo, todos los clientes y todos los usuarios. Ahora los clientes se buscan por DNI o RUC y en las props solo va el cliente genérico.
- Escáner: con Enter se busca de inmediato. Un código exacto se resuelve por el índice único `(tenant_id, code)` y entra al carrito.
- `Products::search()`: una sola búsqueda para la caja, el inventario y la tienda online. Ignora tildes y mayúsculas ("azucar" encuentra "Azúcar"), y los comodines `%` y `_` que escribe el usuario se buscan literalmente.
- Índices: claves foráneas que no tenían índice (`products.id_categories`, `sale_details.*`, `buy_details.*`, `sales.id_customers/id_users`, `promotions` y `providers.id_products`), más `products(tenant_id, name)` para listar ordenado con LIMIT.
- Compras: la lista de productos por reponer tiene un tope de 100 (los más urgentes primero). Con 50k productos eran unos 7 000.
- Tests: `tests/Feature/Performance/CatalogPerformanceTest.php` comprueba el tope de la caja, el mismo número de consultas con 10 y con 300 productos, la búsqueda sin tildes, el escaneo exacto, la sucursal, la tienda online y el kardex del catálogo generado.

**Mediciones** (`EXPLAIN ANALYZE` como `mini_app` bajo RLS, en dev con WSL2)

| Consulta | 50k en el tenant | 200k en el tenant | Tenant chico junto a uno de 200k |
|---|---|---|---|
| Lista inicial de la caja (48 por nombre) | 0,2 ms | 0,2 ms | 0,3 ms |
| Escaneo por código exacto | 0,05 ms | 0,04 ms | — |
| Búsqueda por nombre, término común | 30–130 ms | 118 ms | 0,3 ms |
| Búsqueda por nombre, término raro (recorre el catálogo) | 130 ms | 490 ms | 0,3 ms |
| `count(*)` del listado paginado del panel | — | 47 ms | — |

### ADR-009 — Búsqueda por nombre bajo RLS sin índice de trigramas

- **Contexto:** con RLS forzado, PostgreSQL no usa una condición del usuario como condición de índice si su función no es `LEAKPROOF`, para no evaluarla antes que la política. `ILIKE` (`texticlike`) no lo es, así que los índices GIN de `pg_trgm` quedan sin uso. Lo verificamos: el mismo índice baja la búsqueda de 130 ms a 3 ms solo si se marca `LEAKPROOF`.
- **Decisión:** por ahora no se marcan funciones del sistema como `LEAKPROOF` y no se crean los índices de trigramas, que no se usarían. El costo de buscar depende del catálogo **de cada minimarket**, no del total de la plataforma, porque el filtro por `tenant_id` usa su índice primero. Un minimarket real tiene entre 2 000 y 10 000 productos, y ahí la búsqueda tarda unos 12 ms. El escaneo, el camino caliente de la caja, siempre va por índice.
- **Cuándo revisarla:** cuando un tenant pase de unos 20 000 productos, o si la búsqueda supera los 80 ms p95 en producción. Las opciones, en orden de preferencia:
  1. `ALTER FUNCTION texticlike(text, text) LEAKPROOF` y `app_unaccent` `LEAKPROOF`, hechos por el superusuario en `docker/postgres/initdb`, más los índices GIN. El riesgo residual es que un `ILIKE` con un patrón inválido revele en el mensaje de error si existe un valor, y solo para quien ya ejecuta SQL arbitrario. Requiere revisión del agente secops. Además, el atributo no viaja en `pg_dump`, así que hay que reaplicarlo al restaurar.
  2. Columna `search_vector` (`tsvector`) con índice GIN y `@@`, verificando primero si su operador es `LEAKPROOF`.
  3. Catálogo local en IndexedDB en la caja (§4, Frontend): la búsqueda deja de ir al servidor.

### Segunda ronda (2026-11-27): volumen de ventas, clientes y cajas simultáneas

La revisaron los agentes `dba-postgresql` y `sre-monitoreo`. Volumen de referencia por minimarket: 50k productos, 20 sucursales, 100k clientes, 2 M de ventas, 10 M de líneas y 20 cajas a la vez.

| Área | Antes | Ahora |
|---|---|---|
| Promociones y proveedores | Recibían el catálogo completo | `products.lookup` + `ProductPicker`: 20 resultados de la sucursal |
| Clientes | `Customer::all()` con todas las columnas | `cursorPaginate(50)`, búsqueda por DNI exacto o nombre sin tildes, totales contados en la base |
| Personal y responsables | Incluían a los clientes del storefront | `User::staff()` |
| Panel | Sumaba toda la historia en cada carga | Hoy y el mes, por rango indexado, cacheado 60 s |
| Reportes | Sin rango; `whereMonth` sumaba el mismo mes de todos los años | `ReportPeriod`: 30 días por defecto, un año como máximo, JOIN desde las ventas del período |
| Historial de ventas | `paginate` con `count(*)`, `like` con `orWhereHas` y sin filtros en pantalla | `simplePaginate`, rango de fechas y búsqueda por comprobante, DNI o cliente |
| Kardex y compras | `paginate` o `get()` completos | `simplePaginate`, búsqueda en dos pasos por índice |
| Venta en caja de N líneas | Unas 5 consultas por línea con las filas bloqueadas, y `FOR UPDATE` | 3 consultas en total (`moveMany`), `FOR NO KEY UPDATE` |
| Pedidos pendientes | Recorrían el historial de cada producto | Parten del índice parcial de pendientes |
| Índices | — | Por fecha con `INCLUDE`, parciales de pendientes y del kardex; se quitaron 10 redundantes |
| Caché, sesión y HTTP | Un solo Redis sin tope; nada cacheado | Ver [05 §5](05-infraestructura-docker.md#5-producción-en-el-vps): `TenantCache`, dos Redis, ETag, proxy de confianza, `__Host-` |

**Pendiente:**
- `sales_daily` (resumen diario por sucursal, llenado por un job) para reportes de más de un año.
- Correlativo SUNAT con `voucher_series` (lo tomará la Fase 4).
- Ticket PDF en cola.
- Miniaturas WebP.
- Prueba k6 de 20 cajas y job nocturno de CI.
- Mover los contadores de límites a un Redis sin desalojo.

**Pendiente de la primera ronda:** resuelto en la segunda.
