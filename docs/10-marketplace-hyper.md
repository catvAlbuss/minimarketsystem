# 10 — Marketplace Hyper: una cuenta, varios minimarkets

> Estado: Borrador · Fecha: 2026-11-27

## 1. Idea y opinión

El cliente tiene **una cuenta Hyper**, ve los minimarkets cercanos, compara precios de su lista de compras y pide a uno o a varios. Le ahorra ir de tienda en tienda a preguntar.

**Es una buena idea** y diferencia a Hyper de un software de punto de venta común: convierte a los clientes finales en un canal de ventas para los minimarkets, que es justo lo que ellos pagarían. Hay tres puntos que definen si funciona:

1. **Comparar exige un identificador común.** Solo se pueden comparar productos con el mismo código **EAN/GTIN**, que es justamente lo que lee el escáner. Los productos sin EAN (pan, verduras, a granel) no se comparan: se muestran como "también disponible en esta tienda".
2. **No a todos los minimarkets les gustará que los comparen por precio.** Por eso aparecer en el marketplace es **opcional (opt-in)**, y la comparación muestra más que el precio: distancia, tiempo y costo de delivery, calificación y disponibilidad.
3. **La disponibilidad debe ser confiable.** Si el stock que se muestra no es real, se pierde la confianza. Se muestra "disponible / pocas unidades / agotado" (nunca la cantidad exacta), y solo si el inventario de esa tienda se actualizó recientemente.

## 2. Funciones del cliente

- Buscar un producto y ver en qué tiendas cercanas está y a qué precio.
- **Lista de compras** → "Optimizar": el sistema calcula:
  - el total en cada tienda (con delivery);
  - la combinación más barata entre 2 tiendas como máximo (si conviene a pesar del delivery doble);
  - qué productos faltan en cada opción.
- Carrito dividido: un solo checkout que genera **un pedido por tienda**; cada tienda prepara y entrega el suyo.
- "Mis tiendas" (seguir tiendas), historial unificado de pedidos y comprobantes de todas las tiendas.
- **Recomendaciones**: tiendas cercanas con mejor precio para su lista habitual, ofertas de las tiendas que sigue y alertas de precio ("la leche que compras bajó en Market Norte").

## 3. Arquitectura

Las tablas de cada minimarket están protegidas por RLS, así que el marketplace **nunca** las consulta directamente. Usa un **modelo de lectura público** en tablas de plataforma:

```
Tenant A ─┐  evento ProductPriceChanged / StockLevelChanged / ProductPublished
Tenant B ─┼──▶ cola "marketplace" ──▶ Projector ──▶ marketplace_offers, marketplace_stores (plataforma)
Tenant C ─┘                                               │
                                                          ▼
                     hyper.pe (búsqueda, comparación, lista optimizada)
```

- `marketplace_offers` contiene solo datos públicos: tienda, sucursal, `global_product_id`, nombre, precio, precio de oferta, `in_stock` y fecha de actualización. Nunca costos, stock exacto ni datos de clientes.
- Se actualiza de forma asíncrona (segundos); el precio **final** siempre se recalcula en el checkout contra el tenant, dentro de `TenantContext::run()`.
- Ubicación: distancia con `lat/lng` y radio de delivery por sucursal. Para el inicio basta un filtro por recuadro + fórmula de Haversine; PostGIS solo si hace falta.
- Búsqueda: `pg_trgm` sobre `marketplace_offers.name` + coincidencia exacta por EAN. Meilisearch u OpenSearch solo si las métricas lo justifican.

## 4. Pagos y responsabilidades

- **Fase inicial**: cada pedido se paga **directamente a cada tienda** (Yape/Plin a su número, efectivo contra entrega o tarjeta con su propia cuenta). Hyper no recibe el dinero del cliente, lo que evita la regulación de agregador de pagos.
- **Fase posterior**: pago único en Hyper con reparto a cada tienda (Culqi, Izipay o Mercado Pago marketplace). Requiere contrato con la pasarela y revisión legal y tributaria.
- La comisión del marketplace se factura a la tienda junto con su suscripción.

## 5. Privacidad (Ley 29733)

- La tienda recibe nombre, teléfono y dirección del cliente **solo para los pedidos que este le hace**.
- Términos y consentimientos explícitos al crear la cuenta Hyper (`customer_consents`); el cliente puede dejar de seguir una tienda y pedir la eliminación de su cuenta.
- Las recomendaciones usan el historial del propio cliente; no se comparte su historial entre tiendas.

## 6. Fases

1. **MVP**: cuenta Hyper, tiendas cercanas, búsqueda y comparación por EAN, pedido a una tienda.
2. Lista de compras optimizada + carrito dividido entre 2 tiendas.
3. Recomendaciones, alertas de precio, calificaciones.
4. Pago único con reparto; destacados y productos patrocinados.

## 7. Criterios de aceptación del MVP

- Un producto con el mismo EAN en dos tiendas aparece comparado con precio y distancia.
- Cambiar el precio en el panel se refleja en el marketplace en menos de 30 s.
- Una tienda que no aceptó aparecer en el marketplace no aparece en ninguna búsqueda.
- Con 50 tiendas y 5 000 productos cada una, la búsqueda responde en menos de 150 ms (p95).
