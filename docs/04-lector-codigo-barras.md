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
