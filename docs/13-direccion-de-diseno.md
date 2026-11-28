# 13 — Dirección de diseño: referentes de retail

> Estado: Borrador · Fecha: 2026-11-27
> Referentes elegidos por el negocio: **Promart, Falabella, Plaza Vea y Tottus**.

## 1. Qué se toma y qué no

Se toman **patrones de experiencia** que los clientes peruanos ya conocen de esas tiendas: cómo se busca, cómo se muestran precios y ofertas, cómo se elige delivery o recojo y cómo se compra desde el celular.

**No** se copian logos, nombres, colores, tipografías, fotos, ilustraciones ni textos de esas marcas. Cada minimarket usa **su** marca ([03](03-branding-por-tenant.md)) y Hyper tiene la suya. El objetivo es que el storefront de una bodega se sienta tan confiable y fácil como el de una gran cadena, no que se parezca a una de ellas.

> Antes de diseñar cada pantalla (Fase 5) se revisan los sitios actuales de los cuatro referentes con capturas (skill `playwright-cli`), porque cambian con frecuencia. Lo de abajo son los patrones generales a validar.

## 2. Patrones del storefront del minimarket

**Encabezado**
- Logo del minimarket, **buscador grande** como elemento principal, carrito con contador y acceso a la cuenta.
- Selector **"¿Dónde recibes tu pedido?"**: elegir delivery (dirección) o recojo en tienda (sucursal). Define precios, stock y costo de envío antes de navegar.
- Menú de categorías desplegable (megamenú en escritorio, panel lateral en móvil).

**Portada (inicio)**
- Carrusel de banners de la portada del tenant, con fechas de vigencia.
- Accesos circulares o en tarjetas a las categorías principales.
- Carruseles temáticos: "Ofertas de la semana", "Más vendidos", "Nuevos", "Combos".
- Franja de beneficios: delivery desde S/ X, horario, métodos de pago (Yape, Plin, tarjeta, efectivo).

**Tarjeta de producto** (el componente más importante)
- Imagen cuadrada sobre fondo neutro, marca en texto pequeño, nombre en máximo 2 líneas y presentación (1 L, 500 g).
- Precio: **precio actual destacado**, precio anterior tachado y etiqueta de descuento (`-20%`). Opcional: precio para clientes frecuentes o con puntos.
- **Precio por unidad de medida** (S/ por kg o por L), útil para comparar.
- Botón **"Agregar"** que se convierte en un selector `− 1 +` sin salir de la página.
- Estados claros: agotado, pocas unidades, solo recojo.

**Listado y búsqueda**
- Filtros: categoría, marca, rango de precio, ofertas, disponibilidad; en móvil van en un panel inferior.
- Orden: relevancia, precio ascendente o descendente, más vendidos, descuento.
- Resultados mientras se escribe (sugerencias con imagen y precio) y búsqueda por código EAN.
- Paginación o scroll infinito con virtualización ([08](08-rendimiento-y-escala.md)).

**Ficha de producto**
- Galería, precio con las mismas reglas que la tarjeta, selector de cantidad y "Agregar al carrito".
- Disponibilidad por sucursal y tiempo estimado de entrega.
- Productos relacionados y "comprados juntos" (combos y promociones).

**Carrito y checkout**
- Carrito lateral con resumen, ahorro total y monto que falta para el delivery gratis.
- Checkout corto, en pasos: entrega (delivery o recojo, dirección o sucursal, horario) → datos (DNI o RUC; boleta o factura) → pago → confirmación.
- Invitado permitido; la cuenta Hyper es opcional y se ofrece al final.
- Seguimiento del pedido con línea de tiempo de estados.

**Pie de página y confianza**
- Datos del negocio (razón social, RUC, dirección, horario, WhatsApp), métodos de pago, políticas de cambios y devoluciones.
- **Libro de Reclamaciones virtual**: obligatorio en Perú para comercios que venden por internet. Se agrega como módulo del storefront de cada minimarket (Fase 5).

**Móvil primero**
- La mayoría compra desde el celular: barra inferior fija (Inicio, Categorías, Buscar, Carrito, Cuenta), objetivos táctiles de 44 px o más, imágenes livianas.

### 2.1 Compra sin cuenta (como las grandes cadenas) — 2026-11-27

- **Nadie se queda sin comprar por no tener cuenta.** El checkout pide lo mínimo para entregar y contactar: nombre, apellido y celular (obligatorios); correo recomendado; DNI para boleta (opcional) o RUC para factura.
- **La sede se elige en el carrito**, en el paso de entrega o recojo (se elige sola si hay una). Ya no bloquea la compra.
- Al confirmar: **código del pedido + enlace de seguimiento** (`/pedido/{token}`, 40 caracteres aleatorios, solo dentro de su minimarket por RLS, sin datos de pago). Si dejó correo, le llega el detalle (`OrderPlaced`, cola `mail`).
- **Quién compró y a quién se contacta:** el pedido guarda `contact_name`, `contact_phone` y `contact_email`. El personal ve en el pedido los botones **WhatsApp** (con el mensaje listo) y **Llamar**.
- **El cliente se queda en la tienda.** Al iniciar sesión, el rol `cliente` vuelve a la portada (`App\Http\Responses\LoginResponse`); el personal entra al panel. Tener cuenta es opcional y solo sirve para "Mis pedidos" y para no repetir sus datos.
- Hecho en el carrito: la sede se elige en el paso 2 (tarjetas con dirección y horario); los datos de contacto se recuerdan en el equipo (sin DNI/RUC); los errores del servidor aparecen junto a su campo; pantalla "Pedido recibido" con el código, el enlace (Copiar / Ver mi pedido) y WhatsApp a la tienda. "Mis pedidos" y el seguimiento usan el marco de la tienda (`StorePage`).
- Con RUC (factura) no se crea ficha de cliente: el RUC queda en `contact_document`. El `tracking_token` está oculto en el modelo y solo se envía en el checkout y en "Mis pedidos".
- Siguiente: el checkout es API sin sesión, así que un cliente logueado que compra sin DNI queda como invitado y su pedido no aparece en "Mis pedidos". Hay que pasar el checkout por la sesión (con CSRF) para ligarlo a su cuenta. También: "crea tu cuenta con estos datos" después de comprar, avisos por WhatsApp al cambiar el estado y el logo oscuro sobre fondo oscuro en `StoreHeader`.

## 3. Marketplace Hyper (`hyper.pe`)

Mismos patrones, con lo propio de un marketplace ([10](10-marketplace-hyper.md)):
- La tarjeta de producto muestra **en cuántas tiendas cercanas está** y el **precio más bajo**.
- Vista de comparación: el mismo producto en varias tiendas con precio, distancia, costo y tiempo de delivery y calificación.
- Lista de compras con el botón "Optimizar" y un resumen por tienda.

## 4. Panel y POS (no son tiendas)

El panel del minimarket y la caja **no** imitan a los sitios de retail: son herramientas de trabajo. Se priorizan densidad de información, teclado y escáner, como indica el agente `ux-ui-designer`. Del retail solo se toma la coherencia de marca.

## 5. Cómo se trabaja

1. `ux-ui-designer` + skill `impeccable`: dirección visual del **tema base** a partir de estos patrones; resultado en `DESIGN.md`.
2. `design-system`: tokens; la marca del tenant solo cambia los primitivos.
3. Prototipo de la tarjeta de producto, el encabezado y el checkout móvil, probado con 3 marcas extremas (color claro, oscuro y saturado).
4. Revisión con `interface-review` y `better-accessibility` antes de dar por terminada cada pantalla.
