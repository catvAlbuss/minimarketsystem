# 09 — Planes y monetización

> Estado: Borrador · Fecha: 2026-11-27
> Los precios son **hipótesis para validar** con 10–15 bodegueros antes de publicarlos; no son precios decididos.

## 1. Planes base

| | **Individual** | **Negocio** | **Multisede** | **Empresarial** |
|---|---|---|---|---|
| Para quién | Bodega o minimarket de un solo local | Minimarket que vende online | Cadena pequeña (2–5 locales) | Cadenas, distribuidores, franquicias |
| Sucursales | 1 | 1 | hasta 5 (+ sede adicional) | ilimitadas |
| Usuarios del personal | 2 | 5 | 15 | ilimitados |
| POS + escáner + inventario | ✅ | ✅ | ✅ | ✅ |
| Consultas RUC (padrón SUNAT) | ilimitadas | ilimitadas | ilimitadas | ilimitadas |
| Consultas DNI al mes (`dni_lookups`) | 100 | 300 | 1 000 | 3 000 |
| Productos | ilimitados | ilimitados | ilimitados | ilimitados |
| Storefront (`tienda.hyper.pe`) | catálogo y pedido para recoger | ✅ completo | ✅ | ✅ |
| Delivery (zonas, seguimiento) | add-on | ✅ | ✅ | ✅ |
| Aparecer en el marketplace Hyper | ✅ básico | ✅ | ✅ | ✅ destacado |
| Transferencias entre sedes, reportes consolidados | — | — | ✅ | ✅ |
| Dominio propio | — | add-on | ✅ | ✅ |
| Roles personalizados, auditoría, API | — | — | — | ✅ |
| Soporte | chat | chat | prioritario | ejecutivo dedicado + SLA |
| Precio mensual (hipótesis) | S/ 49 | S/ 89 | S/ 179 | desde S/ 399 o cotización |

- **Ciclo**: mensual o anual; el anual cuesta 10 meses (2 meses gratis, ~17 % de descuento).
- **Prueba gratis** de 14 días del plan Negocio, sin tarjeta.
- **Facturación electrónica**: se vende aparte, porque usa tu API y tiene costo por volumen (§2).

## 2. Add-ons (ingresos adicionales por minimarket)

| Add-on | Modelo |
|--------|--------|
| **Facturación electrónica SUNAT** (tu API) | Paquetes de comprobantes/mes: 300, 1 000, ilimitado. Es el ingreso recurrente más claro: es obligatorio para el negocio |
| Consultas DNI adicionales | paquete mensual, o la tienda conecta su propia cuenta de APIsPERU/json.pe sin tope (Ajustes → Consultas DNI) |
| Sede adicional | precio por sede/mes |
| Usuario adicional | precio por usuario/mes |
| Dominio propio | mensual |
| Delivery (para el plan Individual) | mensual |
| Notificaciones por WhatsApp/SMS al cliente | paquetes de mensajes |
| Programa de puntos y cupones | mensual |
| Carga inicial del catálogo (servicio) | pago único: se cargan sus productos con EAN, fotos y precios |
| Kit de hardware: lector, ticketera, cajón (venta o alquiler) | margen de reventa o alquiler mensual |

## 3. Ingresos del marketplace Hyper

| Fuente | Modelo |
|--------|--------|
| Comisión por pedido del marketplace | % pequeño o monto fijo por pedido entregado (solo pedidos que llegan *por* Hyper, no los del propio storefront de la tienda) |
| Tienda destacada en búsquedas cercanas | pago mensual o por clic |
| Productos patrocinados por marcas (Gloria, Alicorp, etc.) | las marcas pagan por aparecer primero o por promociones en las tiendas |
| **Marketplace B2B de abastecimiento** | distribuidores ofrecen productos a los minimarkets; el reabastecimiento se pide desde el panel; comisión por pedido. Es la línea de mayor potencial a mediano plazo |
| Reportes de mercado agregados y anónimos para marcas | suscripción; requiere revisión legal (Ley 29733) y que nunca identifique tiendas ni clientes |

## 4. Funciones que hacen el producto más vendible

- **Catálogo maestro por EAN** (`global_products`): la tienda escanea un producto y ya aparece con nombre e imagen; solo pone el precio. Reduce el alta de días a horas: es el mejor argumento de venta.
- **Reabastecimiento sugerido**: según ventas y stock mínimo, propone la orden de compra.
- **Alertas** por WhatsApp/correo: stock bajo, productos por vencer, cierre de caja con diferencia.
- **Fiado / crédito a clientes** con límite y recordatorios (muy usado en bodegas).
- **Cierre de caja** con arqueo y reporte diario automático al dueño.
- **App instalable (PWA)** para el dueño: ventas del día en el celular.

## 5. Implementación técnica

- `plans.limits` / `plans.features` y una **copia** en `subscriptions` al contratar (cambiar un plan no altera contratos vigentes), como en MultiFarma.
- `SubscriptionEntitlements` (portado de MultiFarma): `canAddBranch()`, `canUse(PlanFeature::Delivery)`, `remaining(Metric::EDocuments)`. Cada Policy o Action que dependa del plan lo consulta en el servidor.
- `usage_counters` para medir lo que se cobra por uso (comprobantes, pedidos del marketplace).
- Cobro: Culqi (cliente ya existente en MultiFarma) para tarjetas y suscripciones; Yape o transferencia con registro manual de root al inicio.
- **Ciclo de cobro**: `active` → impago → `past_due` (7 días de gracia, con avisos) → `suspended`: el POS **sigue vendiendo** 3 días más para no dejar a la tienda sin operar, luego pasa a solo lectura. La exportación de datos siempre está disponible.
- Cambios de plan prorrateados; al bajar de plan no se borran datos, solo se bloquea crear más de lo permitido.

## 6. Decisiones pendientes

1. Validar precios y límites con bodegueros reales.
2. Precio de los paquetes de facturación electrónica: depende del costo de tu API por comprobante.
3. Comisión del marketplace: ¿porcentaje o monto fijo por pedido?

## Consultas DNI incluidas en el plan (2026-11-28)

- Hyper contrata **una** cuenta de APIsPERU (Premium: S/ 30 al mes + IGV, consultas sin límite) y la usa **en su servidor** para las consultas que incluye cada plan. El token nunca se entrega a las tiendas. Los términos de APIsPERU prohíben revender o compartir las credenciales para que un tercero monte su propio servicio, pero anuncian planes "multiempresa" y "para socios". **Pendiente: confirmar este uso por escrito con APIsPERU, o pasar a su plan de socios.**
- Costo para Hyper: fijo, unos S/ 35,40 al mes con IGV. Con 50 tiendas son unos S/ 0,71 por tienda al mes. El RUC no cuesta: sale del padrón de SUNAT.
- **Contrato:** el cupo va en `limits.dni_lookups` del plan. La suscripción lo copia al contratar, y eso es lo que el cliente ve en el registro ("300 consultas DNI al mes · RUC gratis"). Un contrato sin la clave = 0 (`Entitlements::monthlyQuota`), nunca "sin tope".
- **Conteo:** `document_lookup_usage` por tienda, mes y proveedor (`hyper` = cuenta de la plataforma). Lo que sale del caché no descuenta. El panel de plataforma muestra "DNI este mes" por tienda, y Ajustes → Consultas DNI muestra el cupo usado y lo que queda.
- **Si se agota el cupo:** la caja sigue y el nombre se escribe a mano. La tienda puede subir de plan o conectar su propia cuenta, que reemplaza a la de Hyper y no tiene tope.
