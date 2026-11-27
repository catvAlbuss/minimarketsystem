# 08 — Rendimiento y escala

> Estado: Borrador · Fecha: 2026-11-27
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
- Búsqueda: `ilike` + índice GIN `pg_trgm` sobre `unaccent(name)` (envuelto en una función `IMMUTABLE`).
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

1. `PerformanceSeeder --products=200000` en un tenant y 10 tenants con 5 000 cada uno.
2. Tests de Pest con presupuesto de consultas: `expect(DB::getQueryLog())->toHaveCount(<=15)` en las rutas críticas.
3. `EXPLAIN (ANALYZE, BUFFERS)` de las consultas críticas revisado por el agente `dba-postgresql`: ningún `Seq Scan` sobre `products` en el camino caliente.
4. Pruebas de carga con **k6** (contenedor en `compose.dev.yml`, perfil `carga`): 20 cajas vendiendo y 200 usuarios navegando el storefront.
5. CI: un job nocturno corre el escenario de 50k productos y falla si se supera algún presupuesto.

## 6. Criterio de aceptación

Las metas de §3 se cumplen con 200 000 productos, y los tiempos con 10 y con 200 000 productos no difieren en más de un 20 %.
