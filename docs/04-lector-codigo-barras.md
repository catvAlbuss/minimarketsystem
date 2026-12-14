# 04 — Lector de productos por código de barras

> Estado: Borrador · Fecha: 2026-11-27

## 1. Casos de uso

| Caso | Quién | Dispositivo |
|------|-------|-------------|
| Vender en caja escaneando productos | Cajero | Lector USB/Bluetooth (pistola) |
| Vender desde celular/tablet sin lector | Cajero / dueño de bodega pequeña | Cámara del dispositivo |
| Registrar producto nuevo escaneando su EAN | Logística | Lector o cámara |
| Recibir compra / hacer inventario | Logística | Lector o cámara (modo ráfaga) |
| Productos sin código (pan, verduras) | Cajero | Código interno impreso / búsqueda por nombre / teclas rápidas |
| Productos pesados en balanza | Cajero | EAN-13 con peso/precio embebido (prefijo 20–29) |

## 2. Lectores físicos (USB / Bluetooth HID)

La mayoría de pistolas se comportan como **teclado**: "escriben" el código muy rápido y envían `Enter`. No requieren drivers ni APIs especiales.

Composable `resources/js/composables/useBarcodeScanner.ts`:

- Escucha `keydown` global en la pantalla de POS.
- Acumula caracteres; considera "escaneo" si llegan ≥ 6 caracteres con < 40 ms entre teclas y terminan en `Enter`/`Tab` (umbrales configurables por tenant en `tenant_settings.pos`).
- Si el foco está en un input normal (ej. buscar cliente) y la ráfaga es humana, no interfiere; si es ráfaga de escáner, la captura y evita que se escriba en ese input.
- Emite `onScan(code)`; feedback sonoro (beep OK / error) y visual.
- Opcional: soporte de **prefijo/sufijo** configurado en el lector para detección 100 % fiable.

## 3. Cámara

- Primera opción: API nativa `BarcodeDetector` (Chrome/Edge Android, rápida, sin dependencias).
- Fallback: `@zxing/browser` (Safari/iOS, Firefox), cargado con *dynamic import* solo cuando se abre el escáner.
- Formatos: EAN-13, EAN-8, UPC-A, UPC-E, Code 128, QR.
- Requiere **HTTPS** (o `localhost`) → en la PC de desarrollo sirve `*.hyper.localhost`; para probar la cámara de un celular real en la red local hace falta HTTPS (certificado local de Caddy o un túnel). En producción el TLS ya existe.
- UI: modal con vista de cámara, guía de encuadre, linterna (si `torch` está disponible), modo continuo con *debounce* de 1,5 s para no duplicar el mismo código.

## 4. Backend

- Tabla `product_barcodes` (ver [02](02-modelo-de-datos.md)): un producto puede tener varios códigos (unidad, pack x6 con `units_per_pack = 6`, códigos del proveedor).
- Endpoint: `GET /pos/lookup?code=7750182000017&branch_id=…` → `{ product, price, stock, units_per_pack }`. Índice único `(tenant_id, barcode)` → respuesta en < 20 ms.
- Caché Redis `t{id}:barcode:{code}` invalidada al editar producto/precio.
- Validación de dígito verificador EAN/UPC antes de guardar.
- **EAN-13 de balanza** (prefijo 20–29): `PP CCCCC VVVVV D` → se decodifica código de producto + peso o precio, configurable por tenant.
- Código no encontrado → modal "Producto no registrado: ¿crearlo?" (si el usuario tiene permiso), con el código ya cargado.
- Al registrar un EAN nuevo se busca primero en el **catálogo maestro** `global_products` (Fase 4, ver [09 §4](09-planes-y-monetizacion.md#4-funciones-que-hacen-el-producto-más-vendible)) para autocompletar nombre, marca e imagen; si no está, se puede consultar Open Food Facts. El mismo EAN permite comparar el producto entre tiendas en el marketplace ([10](10-marketplace-hyper.md)).

## 5. Generación e impresión de etiquetas

- Para productos sin EAN: generar código **interno** (`2` + tenant-local seq + dígito verificador, EAN-13 en rango interno) para que no choque con códigos comerciales.
- Librería PHP `picqer/php-barcode-generator` (SVG/PNG) → PDF de etiquetas (A4 en grilla o rollo 50×25 mm para impresora térmica).
- Ticket de venta: opcionalmente imprime el código de barras del comprobante para devoluciones rápidas.

## 6. UX del POS (resumen)

- Pantalla de caja a pantalla completa, foco permanente en "modo escaneo".
- Escanear el mismo producto suma cantidad; `*` + número antes de escanear = multiplicador (ej. `6*` y escanear).
- Atajos: `F2` buscar por nombre, `F4` cliente, `F8` cobrar, `Esc` cancelar ítem.
- Funciona con conexión lenta: el catálogo de la sucursal se precarga y se cachea en el navegador (IndexedDB) para búsqueda local instantánea; la venta se confirma contra el servidor. (Modo offline completo = fase posterior.)

## 7. Criterios de aceptación

- Con un lector USB real, 20 escaneos seguidos se registran sin perder ni duplicar ítems.
- En un Android con Chrome y en un iPhone con Safari, la cámara lee EAN-13 en < 1 s con buena luz.
- Un código de un tenant **no** encuentra productos de otro tenant (test de aislamiento).
- EAN con dígito verificador inválido es rechazado al registrar.

## 8. Conteo de inventario por escaneo (2026-12-02)

Problema: con más de 1 000 productos, contar a mano toma unos 3 días. La meta es hacerlo en medio día.

**Flujo** (`/inventory/counts`, permiso `manage inventory`):

1. **Empezar conteo** de la sucursal. Hay un solo conteo abierto por sucursal (índice único parcial). Si varias personas lo abren a la vez, todas cuentan en el mismo.
2. **Escanear** con la pistola (escribe el código y un Enter) o con la cámara del celular. Hay dos modos:
   - *Escaneo y escribo cuántos hay*: escaneas, escribes la cantidad y Enter. Es el modo para estantes con muchas unidades.
   - *Cada escaneo suma 1*: para productos sueltos.
   - El atajo `24*código` sirve en los dos modos. Un código de pack (`product_barcodes.units_per_pack`) cuenta sus unidades.
   - Cada escaneo **suma** de forma atómica en la base (`ON CONFLICT … counted + n`): el mismo producto en dos góndolas, o dos personas, no se pisan.
   - Hay pitido de confirmación (agudo) o de código nuevo (doble grave), para contar sin mirar la pantalla.
3. **Código desconocido**: se da de alta ahí mismo.
   - El nombre y la foto se sugieren desde `global_products`, que se llena con Open Food Facts: gratis, sin clave, una consulta por EAN para todos los minimarkets, y un «no lo tiene» se reintenta a los 30 días.
   - Basta con revisar el nombre, poner el precio y pulsar Enter.
   - Con precio 0 el producto queda inactivo, para no venderlo a S/ 0.
   - Un código con el dígito verificador mal no se crea.
4. **Revisar y aplicar**:
   - La revisión muestra los productos con diferencia y cualquier total se puede corregir.
   - Los no contados se dejan como están (conteo parcial: un pasillo, una categoría) o se ponen en 0 (conteo de toda la tienda).

**Cálculo**:

- Cada línea guarda el stock del sistema en su último escaneo (`system_at_scan`).
- Al aplicar: `nuevo = actual + contado − system_at_scan`, con un mínimo de 0. Así lo vendido mientras se contaba no aparece como faltante: **no hace falta cerrar la tienda**.
- Cada diferencia entra al kardex como `adjustment` con referencia al conteo.

**Tiempo estimado para 1 000 productos**:

- Producto ya registrado: unos 4 s (escaneo, cantidad y Enter).
- Producto nuevo: unos 15 s (revisar nombre y escribir precio).
- 1 000 productos nuevos con una sola persona: unas 4 horas. Con 2 o 3 personas (pistolas o celulares) en pasillos distintos: de 1,5 a 2 horas.
- Los conteos siguientes, ya con el catálogo cargado: alrededor de 1 hora.

**Pendiente**:

- Lector de cámara en Safari/iOS.
- Conteo ciego: ocultar el stock del sistema a quien cuenta.

## 9. Escaneo en Productos y catálogo colaborativo por EAN (2026-12-02)

**En la pantalla de Productos** (pistola o botón de cámara, sin tener que enfocar un campo):

- Código ya registrado (o el código de su pack): se abre su ficha. Si no está en la página actual, se busca por su código y se abre.
- Código nuevo: se abre «Nuevo producto» con el código puesto y el nombre sugerido. Un código con el dígito verificador mal muestra un aviso y no abre nada.
- Dentro del alta, escanear o escribir el código (Enter o al salir del campo) avisa si ya es de otro producto, con un enlace a su ficha, y sugiere el nombre si está vacío.
- Endpoint: `GET /products/barcode?code=` (permiso `create products` o `edit products`, mismo límite que el conteo).
- **Nueva categoría** desde la ficha (botón «+ Nueva» junto al selector): `POST /categories/quick`, con el mismo permiso y el mismo criterio de catálogo compartido que la pantalla de categorías.

**¿Hay una base de datos de códigos de barras de Perú?**

- **GS1 Perú** asigna los códigos 775… y es la única fuente oficial completa. Su consulta pública (Verified by GS1) está limitada a unas pocas consultas diarias; el acceso masivo o por API es para asociados, previo convenio. Es la opción a evaluar comercialmente si Hyper crece.
- **Open Food Facts** es gratuito y abierto, pero cubre solo una parte de los productos peruanos (en una prueba con 8 productos comunes encontró 2).
- Bases comerciales globales (por ejemplo EAN-Search) son de pago y su cobertura de Perú no está comprobada.

**Catálogo colaborativo de Hyper** (`global_product_contributions`, `App\Catalog\CatalogContributions`):

- Cada alta de producto con un código comercial válido (GTIN de 8, 12, 13 o 14 dígitos con dígito verificador correcto) guarda el código y el nombre de ese minimarket. Una fila por EAN y minimarket; si el minimarket corrige el nombre, se actualiza.
- Solo se guarda lo impreso en el empaque (código y nombre). Nunca precio, costo, stock ni códigos internos (`PAN-001`). El `tenant_id` sale del `TenantContext` y nunca se muestra a otro minimarket.
- Tabla global sin RLS a propósito: la sugerencia necesita contar entre minimarkets.
- Orden de la sugerencia: Open Food Facts (con marca y foto) → el nombre en el que coinciden **al menos 2 minimarkets** (se agrupa sin distinguir mayúsculas ni espacios dobles). Un nombre usado por una sola tienda no se propaga, así un error de tipeo no llega a las demás.
- Con cada minimarket nuevo el catálogo crece solo: es la ventaja propia de Hyper frente a un sistema aislado.

## 10. Productos repetitivos: sabores, tamaños y mínimo por producto (2026-12-03)

Problema: la Casino de S/ 1 viene en 6 sabores, el cereal en 3, la gaseosa en 500 ml, 1 L y 3 L. Registrar cada uno es tedioso y el dueño no es experto. La regla se le presenta en sus palabras:

> **¿Cuesta lo mismo y es del mismo tamaño?** Es el mismo producto, aunque cambie el sabor. **¿Cuesta distinto o es otro tamaño?** Es otro producto.

**«¿Es otro sabor de algo que ya vendes?»** (`SameProductHint.vue`, en Productos y en el Conteo):

- Aparece arriba del alta de un código nuevo, **sin bloquearla**: si se ignora, el alta sigue normal.
- El sistema ofrece hasta 3 productos parecidos (`App\Catalog\SimilarProducts`): compara el nombre sugerido (Open Food Facts o el catálogo de Hyper) con el catálogo, palabra por palabra y sin tildes. Si no hay nombre sugerido, ofrece el último producto registrado, porque lo normal es escanear los sabores uno tras otro.
- **«Sí, otro sabor»**: pide un nombre corto (sugiere la palabra que diferencia, como «Fresa») y agrega el código al producto (`POST /products/{product}/barcodes`, permiso `edit products` y `ProductsPolicy@update`). Desde ese momento se cobra con el mismo precio y descuenta del mismo stock. En el Conteo, además, ese escaneo se cuenta ahí mismo.
- **«Otro tamaño»**: el alta copia la categoría, el precio, el costo y los datos de facturación del parecido. Solo cambia el tamaño en el nombre y el precio.

**En la ficha**, «Otros códigos de barras» pasa a llamarse **«Sabores y empaques que se cobran igual»**:

- Cada código lleva un nombre corto (`product_barcodes.label`: Fresa, Pack x6) y «Trae» (unidades que descuenta).
- Con la ficha abierta, escanear agrega una fila; si el código es de otro producto, avisa y no lo agrega.
- Hasta 30 por producto.
- La lista de productos muestra «N sabores o empaques».

**Mínimo por producto** (`products.low_stock_at`, 5 por defecto): campo «Avísame cuando queden» en la ficha. Reemplaza al 5 fijo en «Para reponer» de Compras, en el Tablero, en la caja y en la tienda online («quedan pocos»).

**Pendiente (etapa siguiente, según lo que pida la tienda)**: grupos con **stock por sabor**. Cada sabor sería un producto unido a un grupo, con precio del grupo, alertas agrupadas («Casino: se acabó Menta»), compras escaneando cada sabor y selector de sabor en la tienda online. Se le preguntaría al dueño una sola vez por grupo: «¿Quieres saber cuántos quedan de cada sabor?».

## 11. Venta por unidad y por paquete: six pack, caja, paquete x20 (2026-12-07)

Problema: la cerveza se vende suelta (S/ 3.80), en six pack (S/ 20) y en caja x24 (S/ 75); el agua, por unidad y en paquete x20. Antes, el código del six pack sumaba 6 unidades **a precio de unidad** (S/ 22.80), y el campo «Precio al por mayor» se guardaba pero no lo usaba nadie.

**Modelo**:

- El stock se lleva **siempre en unidades**.
- Una **presentación** es una fila de `product_barcodes` con `units_per_pack > 1`:
  - `label` es el nombre que pone el dueño. Si no pone ninguno, se muestra «Pack x6».
  - `price` es el precio del paquete. Vacío significa unidades × precio unitario final, que es lo que pasaba antes; así los packs que ya existían siguen igual hasta que el dueño ponga su precio.
  - El código de barras es opcional, porque un paquete armado en la tienda no lo tiene. Un sabor (1 unidad) sí necesita código (`CHECK product_barcodes_code_or_pack`).
- `Pricing::presentationPrice()` calcula el precio del paquete. La promoción en % se aplica solo a la unidad.

**Caja** (`CreatePosSale`):

- Cada línea es «producto + presentación» (`items.*.presentation_id`). El servidor comprueba que el paquete sea de ese producto y toma su precio y sus unidades; lo que mande el navegador se ignora.
- `sale_details.quantity` queda **en unidades** (2 six packs = 12). Por eso el kardex, las anulaciones (`releaseStock`) y los reportes de ventas y ganancia no cambian.
- La línea guarda `presentation_id`, `presentation_name` y `presentation_units` para mostrar «2 × Six pack» en el ticket térmico, el PDF, el correo y el detalle de la venta (`SaleDetail::soldQuantity()` y `displayName()`).
- El stock se valida sumando todas las líneas del mismo producto: 1 caja y 7 sueltas son 31 unidades.
- **Escanear el código del six pack** agrega «Six pack» a su precio (`sales.scan` devuelve `presentation_id`).
- **Tocar un producto que tiene paquetes** abre «¿Cómo lo lleva?»: Unidad, Six pack o Caja con su precio. Las teclas 1, 2 y 3 eligen.

**Ficha del producto**:

- «Sabores que se cobran igual» (código y sabor) y «Se vende también por paquete» (nombre, trae, precio y código si tiene) son secciones separadas.
- Si el paquete no tiene precio, la ficha muestra cuánto cobrará la caja.
- Se quitó «Precio al por mayor» de la ficha. La columna `higher_price` sigue en la base, pero ya no se muestra.

**Compras por caja** (etapa 2, 2026-12-07):

- En Compras → reposición, cada producto con paquetes tiene «¿Cómo lo pides?»: Unidades, o una de sus cajas o paquetes. Con caja, la cantidad son cajas y el costo es **por caja**; debajo se ve «= 72 unidades».
- `BuyController::order` acepta `items.*.presentation_id` y comprueba que la caja sea del producto. `buy_details.quantity` queda **en unidades** (3 cajas x24 = 72), y la línea guarda `presentation_id`, `presentation_name` y `presentation_units`.
- `ReceivePurchase` calcula el costo promedio con `SUM(sub_total)`. Así S/ 25 la caja x24 da 1.0417 por unidad, y no el 1.04 redondeado de `unit_price` (decimal 10,2). En las líneas por unidad el resultado es el mismo que antes.
- Sin costo escrito, la caja vale el costo actual por sus unidades.
- El detalle de compras muestra «3 × Caja = 72 u.».

**Stock en cajas** (etapa 2): Productos y la lista de reposición muestran debajo del stock «2 Caja + 5 u.». Lo calcula `resources/js/lib/packs.ts` de la caja más grande a la más chica. El stock guardado no cambia.

**Tienda online** (etapa 3):

- El catálogo (`/api/storefront/products`) trae `presentations` con el precio del servidor; solo aparecen las que el stock alcanza.
- La tarjeta del producto muestra un botón por paquete («+ Paquete x20 · S/ 25.00»).
- El carrito separa cada presentación en su propia línea (`cartKey`: «producto:presentación»).
- El checkout envía `items.*.presentation_id`. `PlaceOnlineOrder` toma el precio y las unidades del servidor, como la caja.
- El tope por producto (`max_quantity_per_product`) y el de pedidos pendientes por IP se cuentan en **artículos**: un paquete cuenta como uno. La reserva de stock sí se cuenta en unidades.
- El seguimiento del pedido y el correo muestran «Agua · Paquete x20 × 2».

## 12. Bebidas alcohólicas: mayoría de edad, horario del distrito y ley seca (2026-12-07)

- **Producto**: `products.is_alcoholic` (casilla «Es bebida alcohólica (+18)» en la ficha). La tienda online muestra «+18 · Venta solo a mayores de edad».
- **Reglas del minimarket**: `tenants.alcohol_rules` (JSON), en Configuración → Venta de alcohol. Solo la administración general las cambia.
  - Horario permitido según la ordenanza del distrito. Puede cruzar la medianoche (10:00–02:00).
  - Fechas de ley seca. El botón «Agregar ley seca por elecciones» toma el día y arma de 8:00 del día anterior a 8:00 del día siguiente.
  - Las fechas pasadas se descartan al guardar.
  - Sin reglas guardadas no hay restricción: así funcionaba antes.
- `App\Support\AlcoholRules` evalúa la hora en **America/Lima** (la app guarda en UTC). Se aplica:
  - en la caja (`CreatePosSale`): 422 con «… es bebida alcohólica. Ley seca (Elecciones): no se vende alcohol hasta el 13/04 a las 08:00.»;
  - en la tienda online (`PlaceOnlineOrder`), que además exige `adult_confirmed`. El carrito muestra «Soy mayor de 18 años» solo si hay alcohol.
- Los productos que no son alcohol nunca se bloquean.

## 13. Lotes que llegan con otro código (2026-12-07)

Un lote del mismo producto puede llegar con otro código de barras: cambió el empaque o lo embotelló otra planta de la región. No se pierde nada: al escanearlo, la ayuda «¿Es algo que ya vendes con otro código?» lo agrega al producto existente, con el mismo precio y el mismo stock.

Una marca distinta (San Carlos y La Roca) conviene como producto aparte, para saber cuál se vende y a qué costo. Si el dueño las quiere juntas, pueden ir en un producto general con ambos códigos, como los sabores.

Pendiente:

- **Recibir la compra escaneando**: un código desconocido se vincula al producto del pedido en el momento.
- **Vencimiento por lote**: hoy el producto tiene una sola fecha de vencimiento.

## 14. Vender y registrar sin confusión: «Se cobra como», «Llegó mercadería» y ticket automático (2026-12-08)

**Caja: «Se cobra como»** (problema: se escaneaba el six pack y no había cómo cobrar una sola lata).

- Cada línea del ticket con paquetes muestra los botones **Unidad · Six pack x6 · Caja x24**.
- Tocar uno cambia cómo se cobra esa línea y conserva la cantidad: 1 six pack pasa a 1 unidad. Si no alcanza el stock, la línea queda como estaba.
- El servidor vuelve a calcular precio y stock al cobrar, como siempre.

**«Llegó mercadería»** (`/buys/receive`, permiso `create buys`, en el menú Compras):

1. Se escanea cada producto que llegó; el código del paquete entra ya «por paquete». Sin código, se busca por nombre.
2. Se indica cómo llegó (unidades o paquete) y cuántos.
3. Se indica **cuánto se pagó**: por unidad, por paquete o el total del lote.
4. Al guardar (`ReceiveGoods`), se crea la compra **ya recibida** (`ING-…`, proveedor opcional: `buys.id_provider` pasó a ser nullable). Eso hace tres cosas:
   - el stock entra al kardex;
   - el costo del producto se promedia (lotes a 10, 20 y 5 → promedio ponderado por unidades);
   - lo invertido queda en el detalle de compras.

Avisos de costo:

- Mientras se escribe: «Más caro que antes» o «Te cuesta más de lo que lo vendes».
- Al guardar: si el lote subió más de 5 % o cuesta más que el precio de venta, sugiere el precio que mantiene la ganancia en % que tenía el producto. Si no había costo anterior, sugiere un 25 %. Redondea a 10 céntimos hacia arriba.
- El botón «Vender a S/ X» cambia solo el precio (`PATCH products/{id}/price`, Policy `update`).

Ficha del producto:

- **«Lo que te costó cada lote»**: los últimos 10 ingresos recibidos, con fecha, proveedor y costo por unidad (`GET products/{id}/purchases`, permiso `view buys`).
- Las etiquetas dicen **«Precio de venta (lo que cobras)»** y **«Costo (lo que te costó)»**.

**Ticket automático:**

- La caja imprime en un marco oculto (no abre ventanas, así que el navegador no lo bloquea después de cobrar).
- Con el acceso directo `scripts/tienda/caja-windows.ps1` (Chrome con `--kiosk-printing`) sale directo a la ticketera predeterminada. Ver docs/15 «Ticketera».

**Preparado para vender por kilo (más adelante):** hoy el stock y las cantidades son enteros (unidades). Los productos a granel (arroz, azúcar, papa) ya tienen `unit_code = KGM`, y «Llegó mercadería» muestra «kg» para ellos. Para venderlos por peso falta:

- pasar `inventory_stocks.quantity`, `stock_movements`, `sale_details.quantity` y `buy_details.quantity` a decimal (3 decimales);
- aceptar cantidades con decimales en caja, compras y tienda online;
- leer el peso de la balanza o de etiquetas con precio embebido (EAN 2x).

Los paquetes y el costo promedio no cambian: ya trabajan con «unidades base» del producto.

## 15. «Tu inversión», «¿Cómo lo vendes?» y productos sin costo (2026-12-08)

- **Tablero de gerencia → «Tu inversión»**:
  - **Invertiste en mercadería**: compras recibidas en el mes (`ProfitReport::invested()`, por `buys.received_at`).
  - **Ganaste vendiendo**: lo vendido menos lo que costó lo vendido.
  - **En tu almacén**: stock × costo. Muestra también lo que se cobraría vendiéndolo todo, al precio final con promoción.
  - **Por ganar**: la diferencia entre las dos cifras de «En tu almacén» (`ProfitReport::stockValue()`).
  - Si hay productos activos con stock y sin costo, un aviso lleva a **Productos → «Sin costo»** (`?without_cost=1`) para completarlos.
- **Ficha del producto → «¿Cómo lo vendes?»**: tabla con la unidad y cada paquete (trae, cobras, te cuesta, ganas). Es solo de lectura y se calcula mientras se escribe. El precio de un paquete sin precio propio se muestra igual que lo cobra la caja: unidades × precio final.
- **«Llegó mercadería» con un código desconocido**: «Registrarlo» abre Productos en otra pestaña con el alta y el código puesto (`/products?scan=…`), sin perder lo que ya se estaba ingresando.

## 16. Pago dividido: una parte en Yape/Plin/tarjeta y otra en efectivo (2026-12-14)

- **Problema**: una venta guardaba un solo medio de pago. Si el cliente pagaba S/ 10 por Yape y S/ 8.50 en efectivo, toda la venta entraba como efectivo (o como Yape) y la caja no cuadraba.
- **En caja**: «Cobrar» → medio de pago → **«Dividir el pago en dos medios»** (tecla 5). Se escribe la parte del primer medio y el resto se calcula solo en el segundo. El vuelto se calcula sobre la parte en efectivo.
- **Datos**: `sales.payments` (jsonb, `[{method, amount}]`); `null` = un solo medio. `payment_method` conserva el medio de mayor monto. `CreatePosSale` rechaza la venta si las partes no suman el total del servidor.
- **Arqueo**: `CashSession::totalsByPaymentMethod()` suma cada parte en su medio. La venta dividida cuenta en los dos medios, pero es una sola en el total de ventas del turno.
- **Se ve** en el ticket (impreso, PDF y correo), el historial y «Mis pedidos».
- Las ventas anteriores no cambian: las que se cobraron divididas antes de esta versión siguen en un solo medio.
