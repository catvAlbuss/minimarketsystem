# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Cajeros y personal de mostrador** de bodegas y minimarkets peruanos: venden todo el día con PC o laptop y lector de código de barras (pistola USB), con prisa y con clientes esperando. Muchos tienen poca experiencia con computadoras: la interfaz debe poder usarse sin capacitación ("que un niño de 4 años pueda manejarlo", en palabras del dueño del producto).
- **Dueño, gerencia y administración**: revisan desde el celular o la tablet si el negocio es rentable — ganancias y pérdidas, sedes, personal, proveedores, si la caja cuadra, ganancias diarias y gastos externos (almuerzo, pasajes, servicios). A gerencia le importa menos el detalle de productos que la rentabilidad.
- **Logística**: recibe compras, ajusta inventario y transfiere mercadería entre sedes, con lector o celular.
- **Clientes finales** de cada minimarket: compran en su tienda online (storefront), sobre todo desde el celular, con delivery o recojo.
- **Hyper (plataforma)**: administra los minimarkets que alquilan el servicio (planes, suscripciones, soporte).

Equipos: mixto — PC/laptop con lector en la caja; celular o tablet para dueño, gerencia e inventario.

## Product Purpose

SaaS multi-minimarket ("Hyper MiniMarket"): cada minimarket alquila el sistema y obtiene su caja (POS con escáner), inventario por sede con kardex, compras, caja con arqueo, reportes de rentabilidad y su propia tienda online con su marca. El éxito es que el negocio venda rápido en mostrador y online desde el mismo inventario, que el dueño sepa cada día si gana o pierde, y que el personal lo use con gusto, no por obligación.

## Positioning

Un solo sistema para la bodega peruana que vende en mostrador y online desde el mismo stock, multi-sede, con la marca de cada tienda, y un marketplace Hyper donde el cliente compara tiendas cercanas. Facturación electrónica SUNAT con la API propia del dueño del producto.

## Operating Context

- Mostrador: escaneo continuo (lector USB, cámara del celular), cobro en efectivo, tarjeta (POS físico aparte), Yape o Plin; turnos de caja con fondo inicial y arqueo al cierre.
- Gastos externos: el cajero registra lo que paga desde su caja (se descuenta del arqueo) y el administrador registra gastos aparte de la caja.
- Costo de productos: se ingresa en la ficha y se actualiza con cada compra recibida (costo promedio); de ahí salen ganancias y pérdidas.
- Multisede: catálogo compartido, stock por sucursal, transferencias entre sedes (planes Multisede y Empresarial).
- Perú: soles (S/), IGV 18 % incluido en el precio, boleta/factura, DNI/RUC, Yape/Plin, Libro de Reclamaciones.

## Capabilities and Constraints

- Laravel 13 + Inertia 3 + Vue 3 + Tailwind 4 + shadcn-vue; PostgreSQL con RLS por minimarket; Redis.
- Roles: root, gerencia (managment), administración general, logística general, administrador de sede, logística, cajero, asistente, cliente. Cada rol ve un panel distinto.
- Alertas con SweetAlert2 (ya instalado); iconos lucide.
- Precios, totales, stock y sucursal se deciden en el servidor.
- Pendientes externos: facturación SUNAT (documentación de la API), Culqi (claves), Turnstile, dominio de producción. Cámara en iPhone en pausa.

## Brand Commitments

- Cada minimarket usa **su** marca (logo, color, portada) en su panel y su tienda online (docs/03-branding-por-tenant.md). Hyper tiene la suya para la plataforma.
- Referentes de experiencia retail elegidos por el negocio: Tottus, Plaza Vea, Promart, Oechsle, Falabella. Se toman patrones, nunca logos, colores, tipografías, fotos ni textos de esas marcas (docs/13-direccion-de-diseno.md).
- El dueño del producto rechaza explícitamente el "diseño de IA": nada que, por la letra o el color, delate una interfaz generada.

## Evidence on Hand

- Datos de demostración (DemoSeeder): productos peruanos de ejemplo, dos tiendas demo (bodega-demo, market-norte). No hay logos ni fotos reales de clientes: no se inventan testimonios, clientes ni cifras.

## Product Principles

1. **Obvio a la primera**: cada pantalla tiene una acción principal evidente; nada se aprende leyendo un manual.
2. **La plata primero**: lo que más importa a cada rol (vender, cuadrar la caja, saber si se gana) está arriba y en grande.
3. **Rápido en el mostrador**: el escáner y el teclado mandan; ningún clic de más cuando hay cola.
4. **La tienda es del cliente**: la marca del minimarket manda en su panel y su storefront; Hyper se nota poco.
5. **Verdad del servidor**: lo que se muestra (precio, stock, totales) es lo que se cobra.

## Accessibility & Inclusion

- Usuarios con poca alfabetización digital: textos cortos y concretos en español peruano, iconos acompañados de texto, objetivos táctiles de 44 px o más, contraste WCAG AA, foco visible y uso completo con teclado en la caja.
