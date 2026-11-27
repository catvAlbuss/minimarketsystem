---
name: Hyper MiniMarket
description: Panel, caja y tienda online de cada minimarket, leídos como letreros de ruta.
colors:
  brand: "#1f5fbf"
  brand-foreground: "#ffffff"
  ground: "oklch(0.975 0.005 250)"
  card: "oklch(1 0 0)"
  foreground: "oklch(0.21 0.02 258)"
  secondary: "oklch(0.94 0.008 250)"
  secondary-foreground: "oklch(0.25 0.02 258)"
  muted: "oklch(0.95 0.006 250)"
  muted-foreground: "oklch(0.47 0.02 258)"
  accent: "oklch(0.94 0.012 250)"
  border: "oklch(0.9 0.008 250)"
  input: "oklch(0.86 0.01 250)"
  rail: "oklch(0.22 0.025 258)"
  rail-foreground: "oklch(0.96 0.005 250)"
  rail-muted: "oklch(0.72 0.02 258)"
  rail-accent: "oklch(0.29 0.03 258)"
  now: "oklch(0.86 0.16 92)"
  now-foreground: "oklch(0.22 0.03 80)"
  route-blue: "oklch(0.5 0.16 255)"
  route-red: "oklch(0.56 0.2 27)"
  route-green: "oklch(0.55 0.14 152)"
  route-orange: "oklch(0.66 0.17 52)"
  route-purple: "oklch(0.5 0.17 305)"
  route-teal: "oklch(0.55 0.1 205)"
  success: "oklch(0.52 0.13 152)"
  warning: "oklch(0.62 0.15 70)"
  destructive: "oklch(0.55 0.2 27)"
  destructive-foreground: "oklch(0.99 0 0)"
  night-ground: "oklch(0.18 0.02 258)"
  night-card: "oklch(0.22 0.022 258)"
  night-foreground: "oklch(0.95 0.006 250)"
  night-muted-foreground: "oklch(0.72 0.02 258)"
  night-border: "oklch(0.31 0.022 258)"
  night-rail: "oklch(0.14 0.018 258)"
  night-success: "oklch(0.7 0.14 152)"
  night-warning: "oklch(0.78 0.14 75)"
  night-destructive: "oklch(0.68 0.19 25)"
typography:
  poster:
    fontFamily: "Barlow Condensed, Barlow, ui-sans-serif, sans-serif"
    fontSize: "4.5rem"
    fontWeight: 800
    lineHeight: 0.95
    letterSpacing: "-0.01em"
    fontFeature: "'tnum'"
  figure:
    fontFamily: "Barlow Condensed, Barlow, ui-sans-serif, sans-serif"
    fontSize: "2.25rem"
    fontWeight: 800
    lineHeight: 0.95
    letterSpacing: "-0.01em"
    fontFeature: "'tnum'"
  headline:
    fontFamily: "Barlow Condensed, Barlow, ui-sans-serif, sans-serif"
    fontSize: "2.25rem"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "0.02em"
  title:
    fontFamily: "Barlow Condensed, Barlow, ui-sans-serif, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "0.02em"
  plate-small:
    fontFamily: "Barlow Condensed, Barlow, ui-sans-serif, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "0.02em"
  body:
    fontFamily: "Barlow, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.5
    fontFeature: "'kern', 'liga'"
  body-dense:
    fontFamily: "Barlow, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.43
    fontFeature: "'tnum'"
  label:
    fontFamily: "Barlow, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1.43
rounded:
  sm: "2px"
  md: "4px"
  lg: "6px"
  xl: "12px"
  full: "9999px"
spacing:
  grid: "4px"
  gutter-mobile: "12px"
  gutter-tablet: "24px"
  gutter-desktop: "32px"
  stack: "24px"
  touch: "44px"
  scan: "64px"
components:
  button-primary:
    backgroundColor: "{colors.brand}"
    textColor: "{colors.brand-foreground}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "0 16px"
    height: "44px"
  button-secondary:
    backgroundColor: "{colors.card}"
    textColor: "{colors.foreground}"
    rounded: "{rounded.md}"
    padding: "0 16px"
    height: "44px"
  button-row-action:
    textColor: "{colors.foreground}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "44px"
  button-charge:
    backgroundColor: "{colors.brand}"
    textColor: "{colors.brand-foreground}"
    rounded: "{rounded.lg}"
    padding: "0 20px"
    height: "64px"
  input-field:
    backgroundColor: "{colors.card}"
    textColor: "{colors.foreground}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "44px"
  input-scan:
    backgroundColor: "{colors.card}"
    textColor: "{colors.foreground}"
    rounded: "{rounded.lg}"
    height: "64px"
  chip-branch:
    backgroundColor: "{colors.secondary}"
    textColor: "{colors.secondary-foreground}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "2px 8px"
  badge-now:
    backgroundColor: "{colors.now}"
    textColor: "{colors.now-foreground}"
    rounded: "{rounded.md}"
    padding: "2px 8px"
  stamp-void:
    textColor: "{colors.destructive}"
    typography: "{typography.plate-small}"
    rounded: "{rounded.sm}"
    padding: "2px 6px"
  card:
    backgroundColor: "{colors.card}"
    textColor: "{colors.foreground}"
    rounded: "{rounded.lg}"
  rail:
    backgroundColor: "{colors.rail}"
    textColor: "{colors.rail-foreground}"
  rail-item-active:
    backgroundColor: "{colors.rail-accent}"
    textColor: "{colors.rail-foreground}"
    height: "44px"
  alert-dialog:
    backgroundColor: "{colors.card}"
    textColor: "{colors.foreground}"
    rounded: "{rounded.xl}"
    padding: "28px 24px 24px"
  toast:
    backgroundColor: "{colors.rail}"
    textColor: "{colors.rail-foreground}"
    rounded: "10px"
---

# Design System: Hyper MiniMarket

## Overview

**Creative North Star: "Letrero de ruta"**

El negocio se lee como el letrero de destino de una combi limeña. Cada sede es una ruta con su tinta fija; el turno de caja es un recorrido con paradas (apertura, ventas, gastos, cierre); lo que está pasando ahora va en un amarillo que nadie más usa; lo anulado se estampa como un boleto sellado, nunca desaparece. Los títulos de área son letreros: condensada de señalética, mayúsculas, junto a una franja de color. La cifra que importa a cada rol (ganancia de hoy, efectivo esperado en caja) se lee a dos metros.

El mundo es de luz de día y de mostrador: fondo blanco frío, tarjetas blancas, un riel lateral en tinta asfalto con la marca del minimarket como franja superior. La densidad es de herramienta de trabajo (tablas, filas, cifras tabulares), pero cada pantalla tiene una sola acción evidente en el color de la marca y todo objetivo táctil mide al menos 44 px. La noche (modo oscuro) cambia el fondo a asfalto y conserva las mismas tintas de ruta.

Rechazos confirmados: el panel gris de tarjetas idénticas con un solo acento (lo rechaza la tesis del mundo) y todo lo que delate una interfaz generada por la letra o el color (lo rechaza el dueño del producto). Los referentes retail (Tottus, Plaza Vea, Promart, Oechsle, Falabella) aportan patrones, nunca marca.

**Key Characteristics:**
- Sedes = rutas con tinta fija, idéntica en chips, gráficos y transferencias.
- Amarillo "ahora" reservado: parada actual, ítem activo del riel, lo que pide atención.
- Títulos como letreros: Barlow Condensed 700 en mayúsculas junto a una franja de 6 px.
- Cifras de cartel en Barlow Condensed 800, siempre tabulares.
- Riel de asfalto con la marca del minimarket como franja; la marca es el único color de acción.
- Anulado se estampa (sello girado, borde rojo); el registro sigue visible.
- Todo control mide 44 px; el escáner y el botón de cobrar, 64 px.

## Colors

Neutros fríos de un solo matiz (azul pizarra, 250–258°), una marca que cambia por minimarket, un amarillo reservado y seis tintas de ruta de igual peso.

### Primary
- **Marca del minimarket** (brand, por defecto `#1f5fbf`): botón principal, enlaces, franja del riel, franja de los letreros sin sede, anillo de foco, cursor de texto, selección (22 %), barra de carga. El servidor la inyecta por tienda (`html:root{--brand;--brand-foreground}`) y la oscurece hasta 3:1 sobre blanco; el texto sobre la marca es blanco o casi negro (`#181c26`), el que más contraste dé.

### Secondary
- **Tintas de ruta** (route-blue, route-red, route-green, route-orange, route-purple, route-teal): una por sede, asignada por posición del id ordenado, de modo que la misma sede tiene el mismo color en toda la app. Se ven en la franja del letrero de una sede, en el cuadro del chip de sede, en las series de gráficos por sede y en el origen/destino de las transferencias.

### Tertiary
- **Amarillo "ahora"** (now, con now-foreground casi negro cálido): la parada actual de la ruta del día, el icono del ítem activo del riel, el estado "en curso", los avisos que piden atención (suscripción, suplantación) y la barra de progreso del aviso breve. Nunca se asigna a una sede.

### Neutral
- **Blanco frío** (ground): fondo de la página y del `html` antes de cargar.
- **Tarjeta** (card): superficies de trabajo, campos, paneles laterales, diálogos.
- **Tinta pizarra** (foreground): texto principal y de los estados (el color va en el fondo o el icono, no en el texto).
- **Pizarra media** (muted-foreground): etiquetas de cifras, ayudas, metadatos.
- **Gris frío** (secondary, muted, accent): chips, fondos de cabecera de tabla, hover de filas y acciones.
- **Línea** (border) e **Hilo de campo** (input): divisiones y bordes de control.
- **Asfalto** (rail, rail-foreground, rail-muted, rail-accent): riel lateral, aviso breve, escáner de cámara. En la noche el asfalto baja a night-rail.
- **Estado** (success, warning, destructive y sus variantes night-*): ganancia y "cuadra", advertencia, error y pérdida. En la noche se aclaran para mantener AA sobre asfalto.

### Named Rules
**La Regla del Amarillo Reservado.** El amarillo "ahora" marca dónde estás y qué pide atención, y nada más. Nunca es una tinta de sede, nunca un acento decorativo, nunca un botón.

**La Regla de la Tinta Fija.** El color de una sede sale de `routeInk(id, ids)` y es el mismo en cualquier pantalla. Si una superficie pinta una sede, usa esa función; no elige un color a mano.

**La Regla del Texto Neutro.** En estados y avisos, el color vive en el fondo tenue (12–15 %), el anillo o el icono; el texto queda en foreground para pasar AA en claro y oscuro. Nunca se comunica un estado solo con color: siempre hay texto, y casi siempre icono.

**La Regla de la Marca Única.** La marca es el único color de acción. Un botón principal por área; lo demás es secundario (borde y tarjeta) o acción de fila (sin fondo).

## Typography

**Display Font:** Barlow Condensed (con Barlow, ui-sans-serif), pesos 600/700/800, alojada en `/fonts/barlow`.
**Body Font:** Barlow (con ui-sans-serif, system-ui), pesos 400/500/600/700, alojada en `/fonts/barlow`.

**Character:** Una grotesca nacida de la señalética vial y su versión condensada: la condensada titula como un letrero y carga las cifras grandes; la normal se lee cómoda en tablas y formularios. Se precargan Barlow 500 y Barlow Condensed 700.

### Hierarchy
- **Cifra de cartel** (Condensada 800, 3.75–4.5 rem, interlineado 0.95, tabular): la cifra principal de un área (efectivo esperado en caja, ganancia de hoy). Una por pantalla.
- **Cifra** (Condensada 800, 1.5–3 rem, 0.95, tabular): cifras de la franja de resumen; la primera va un paso más grande que las demás. Precios en tarjetas de la tienda (1.75 rem).
- **Headline / letrero de página** (Condensada 700, mayúsculas, 1.875 rem → 2.25 rem desde sm, interlineado 1, +0.02em): el `h1` de cada área, siempre junto a su franja.
- **Title** (Condensada 700, mayúsculas, 1.5 rem): títulos de panel lateral, de bloques de caja, de estado vacío.
- **Letrero chico** (Condensada 700, mayúsculas, 1.25 rem): `h2` de sección, paradas de la ruta, sellos.
- **Body** (Barlow 400, 1 rem, 1.5): texto, campos (1 rem en móvil para que iOS no haga zoom; 0.875 rem desde sm en los campos de catálogo), tablas de caja y personas.
- **Body denso** (Barlow 400, 0.875 rem, tabular): tablas de catálogo, compras, kardex; ayudas y metadatos.
- **Label** (Barlow 600, 0.875 rem): etiquetas de campo (siempre visibles, nunca solo placeholder), chips, estados.
- **Hero de tienda** (Condensada 700, `clamp(3rem, 11vw, 6rem)`, 0.88, máx. 14ch): solo el nombre del minimarket en la portada de su tienda online.

### Named Rules
**La Regla del Letrero.** Mayúsculas solo en la condensada y solo en títulos, paradas y sellos. El cuerpo nunca va en mayúsculas ni con tracking abierto.

**La Regla de la Cifra Tabular.** Toda tabla y toda cifra usa números tabulares (`table`, `.tabular`, `.figure-poster`), para que las columnas de soles se alineen.

## Layout

El panel es riel + área de trabajo a ancho completo, sin contenedor angosto. El riel (shadcn sidebar, colapsable a iconos) agrupa la navegación por tareas (Vender, Caja, Stock, Compras, Personas, Reportes) y lleva arriba la franja de marca de 6 px y el monograma de la tienda. La barra superior es pegajosa, 56 px, con el botón del riel (44 px), la miga ("Estás en") que en móvil muestra solo el área actual y el cambio claro/oscuro.

- **Retícula:** todo alinea a 4 px.
- **Márgenes de página:** 12 px en móvil, 24 px desde sm, 32 px desde lg; 20 px arriba (28 px desde lg).
- **Ritmo vertical:** bloques de un área separados 24 px; dentro de un formulario, secciones separadas 24 px y campos 16–20 px; etiqueta, campo y ayuda a 6 px.
- **Franja de cifras:** una sola pieza con divisiones internas, no tarjetas sueltas. En móvil cada cifra es una fila (etiqueta a la izquierda, cifra a la derecha); desde sm, columnas iguales.
- **Tablas → filas en móvil:** las listas de registros muestran una `table` desde md y una lista de filas (`ul` con divisiones) por debajo; las columnas secundarias aparecen recién desde lg. Las filas móviles conservan nombre, cifra y acciones de 44 px.
- **Caja (POS):** escáner de 64 px arriba, grilla de productos y ticket pegajoso a la derecha desde lg; en móvil el ticket baja a un cajón inferior respetando el área segura.
- **Tienda online:** cabecera pegajosa en la marca, portada en la marca, estantes de productos; en móvil, barra de pestañas inferior fija.

**La Regla del Rango.** Toda lista dice qué muestra ("Mostrando 20 de 143 clientes"), arriba de la lista o en el paginador.

## Elevation & Depth

El sistema es plano y con bordes: la profundidad se lee por tarjetas blancas con línea sobre el blanco frío y por el asfalto del riel. Las sombras son raras, siempre difusas, negativas en el spread y teñidas con asfalto o primer plano (`color-mix`), nunca negras ni desplazadas en duro.

### Shadow Vocabulary
- **Control** (`shadow-xs` de Tailwind): campos y botón principal, apenas un borde inferior.
- **Ticket y escáner** (`0 8px 24px -16px color-mix(in oklch, var(--rail) 40%, transparent)`): el ticket de la caja y el campo de escaneo flotan sobre la grilla.
- **Botón de cobrar** (`0 8px 20px -10px var(--brand)`): el halo de la marca bajo la acción más importante de la caja.
- **Diálogo** (`0 24px 48px -16px color-mix(in oklch, var(--rail) 45%, transparent)`): alertas y tarjeta de ingreso.
- **Cajón inferior** (`0 -8px 24px -12px color-mix(in oklch, var(--rail) 40%, transparent)`): ticket móvil.

### Named Rules
**La Regla de lo Plano por Defecto.** En reposo, borde y no sombra. La sombra solo separa lo que flota (ticket, diálogo, cajón, menú de búsqueda) o responde a un hover en la tienda.

## Shapes

Esquinas apenas suavizadas: 4 px en controles y chips, 6 px en tarjetas, tablas y paneles, 12 px solo en alertas y el escáner de cámara. Lo redondo es para puntos de estado, avatares de iniciales, las paradas de la ruta y los contadores. La franja de un letrero es una barra vertical de 6 px con extremos redondos. Las líneas de la ruta del día solo corren en horizontal (vertical en móvil) y doblan a 90°, nunca en diagonal ni en curva. El sello de anulado es el único elemento girado (-3°).

## Components

### Buttons
Firmes y táctiles, en la marca.
- **Shape:** esquinas de 4 px; alto de 44 px; texto de 1 rem (0.875 rem desde sm en catálogo), peso 600.
- **Primary:** fondo marca, texto brand-foreground, icono a la izquierda. Una por área.
- **Hover / Active / Focus:** marca al 90 %; al presionar baja 1 px; foco con contorno de 2 px en la marca separado 2 px.
- **Secondary:** tarjeta con borde de campo; hover en gris frío.
- **Acción de fila:** sin fondo, icono + texto, mínimo 44 × 44 px; la peligrosa en rojo con hover rojo al 10 %.
- **Cobrar (caja):** marca, 64 px de alto, esquinas de 6 px, halo de la marca.
- **Carga:** spinner a la izquierda y texto en gerundio ("Guardando…"); deshabilitado al 60 %.

### Chips
- **Chip de sede:** fondo gris frío, cuadro de 10 px en la tinta de la sede, nombre en 600.
- **Estado:** fondo tenue del tono + anillo + icono en el tono + texto en foreground (ok, advertencia, peligro, apagado, ahora, marca). "Ahora" va en amarillo lleno con texto now-foreground.
- **Activo / inactivo:** punto de 8 px (verde de éxito o gris) + texto.

### Sello de anulado
Letrero chico en rojo, borde de 2 px rojo, esquinas de 2 px, girado -3°. Reemplaza al chip de estado de una venta o parada anulada; el total queda tachado y el registro sigue en su lugar.

### Cards / Containers
- **Corner Style:** 6 px.
- **Background:** tarjeta blanca (night-card en la noche) sobre el blanco frío.
- **Shadow Strategy:** ninguna en reposo (ver Elevation & Depth).
- **Border:** línea de 1 px.
- **Internal Padding:** 16 px; 20 px desde sm en franjas de cifras.

### Inputs / Fields
- **Style:** 44 px de alto, tarjeta, hilo de campo de 1 px, esquinas de 4 px, padding horizontal de 12 px, `shadow-xs`. La búsqueda lleva lupa a la izquierda y, a la derecha, spinner mientras busca o botón de borrar de 44 px.
- **Focus:** borde en la marca y halo de 3 px de la marca al 30–35 %.
- **Error / Disabled:** borde rojo y mensaje rojo debajo con `role="alert"`; deshabilitado en gris apagado. Etiqueta en 600 arriba, "(opcional)" en pizarra media, ayuda debajo.
- **Escáner de caja:** 64 px, borde de 2 px, texto de 1.25 rem, sombra de ticket.

### Formularios en panel lateral
Crear y editar se hace en un panel lateral derecho (Sheet) a ancho completo en móvil y de 32–42 rem desde sm (ancho opcional de 42 rem). Cabecera con título en letrero (1.5 rem) y descripción; cuerpo con scroll propio; pie fijo con Cancelar y la acción principal, alineados a la derecha (apilados en móvil, la principal arriba). Antes de abrir una alerta de confirmación se espera a que el panel termine de cerrarse (320 ms).

### Tablas y filas
Cabecera en gris frío al 50–60 % con texto de 0.875 rem en pizarra media; filas divididas por línea; cifras alineadas a la derecha y tabulares. Debajo de md, cada registro es una fila de lista con las mismas acciones. Mientras se recarga, la tabla baja a 60 % de opacidad y una barra de 2 px en la marca corre arriba.

### Estados
- **Vacío:** centrado, icono lucide de 28–40 px, título en letrero (1.25 rem), una línea de ayuda y, si aplica, la acción para crear el primero.
- **Carga:** esqueletos que imitan la fila (círculo + dos líneas) en listas; barra de marca de 2 px al refrescar; spinner en el botón que espera.
- **Error:** tono rojo con `role="alert"`; el texto dice qué pasó y qué hacer.
- **Sin conexión:** franja roja tenue con anillo, icono de wifi tachado, "No se pudo actualizar la lista. Revisa tu conexión a internet." y botón Reintentar de 44 px.

### Alertas y avisos
SweetAlert2 sin su estilo propio, vestido con los tokens: tarjeta de 12 px de esquina y máx. 28 rem, título en condensada 700 de 1.6 rem, texto de 1 rem en pizarra media, botones de 44 px (confirmar en la marca, peligro en rojo, cancelar en gris frío) con la acción principal a la derecha. El título dice qué pasó; el botón dice qué hace ("Sí, continuar", "Listo", "Entendido"). El aviso breve va arriba a la derecha en asfalto, 2.6 s, con barra de progreso amarilla.

### Navigation
- **Riel:** asfalto, franja de marca de 6 px arriba, monograma de 36 px en la marca, nombre de la tienda en letrero. Grupos con rótulo en letrero de 0.75 rem en rail-muted. Ítems de 44 px; activo con fondo rail-accent, texto 600 e icono en amarillo "ahora"; inactivos con icono en rail-muted.
- **Móvil:** el riel es un panel deslizable; la miga muestra solo el área actual.

### Letrero de área (signature)
Franja vertical de 6 px en la tinta de la sede (o la marca si no hay sede), título condensado en mayúsculas (`h1` 1.875 → 2.25 rem; `h2` 1.25 rem), subtítulo opcional en pizarra media y, a la derecha, la acción del área. Encabeza toda área del panel.

### La ruta del día (signature)
El turno de caja como recorrido: paradas en fila horizontal desde sm (columna en móvil), unidas por una línea de 4 px que se pinta en la tinta (o la marca) en los tramos hechos y en línea gris en los pendientes. Parada: círculo de 20 px con borde de 4 px (hecha: tinta; ahora: amarillo lleno con halo de 4 px; pendiente: gris; anulada: rojo), nombre en letrero chico, monto en cifra de 1.5 rem, hora y nota en pizarra media. La anulada lleva el sello.

### Tienda online
Misma familia tipográfica y tokens; la marca del minimarket manda: cabecera y portada en la marca con texto brand-foreground, nombre de la tienda en letrero grande, precios en cifra condensada, agregar al carrito en la marca (44 px) que se convierte en un selector de cantidad con borde de marca. La etiqueta de descuento va en rojo con cifra condensada.

## Do's and Don'ts

### Do:
- **Do** encabezar cada área con el letrero (franja de 6 px + condensada 700 en mayúsculas) y una sola acción principal en la marca.
- **Do** pintar cada sede con `routeInk(id, ids)`, igual en chips, gráficos y transferencias.
- **Do** reservar el amarillo "ahora" para la parada actual, el ítem activo del riel y lo que pide atención.
- **Do** estampar lo anulado (sello rojo girado -3°, total tachado) y dejarlo visible.
- **Do** dar 44 px a todo control y acción de fila, y 64 px al escáner y al botón de cobrar.
- **Do** mostrar las cifras con números tabulares y la cifra principal del rol a escala de cartel.
- **Do** crear y editar en panel lateral derecho con pie fijo (Cancelar + acción).
- **Do** pasar las tablas a filas por debajo de md y decir qué rango muestra cada lista.
- **Do** cubrir vacío, carga, error y sin conexión en toda lista que pide datos al servidor.
- **Do** dejar el foco visible (2 px en la marca, separado 2 px) y respetar `prefers-reduced-motion` (las animaciones bajan a 0.01 ms).
- **Do** animar entradas con `rise` (420 ms, `cubic-bezier(0.16, 1, 0.3, 1)`, sube 6 px) y micro-respuestas de 260–380 ms con la misma curva.

### Don't:
- **Don't** asignar el amarillo "ahora" a una sede ni usarlo como acento o botón.
- **Don't** usar otra familia que Barlow / Barlow Condensed, ni cargar fuentes desde terceros.
- **Don't** poner rótulos chicos en mayúsculas encima de los títulos: el letrero es el título.
- **Don't** construir el panel gris de tarjetas idénticas con un acento; las cifras van en una franja con divisiones.
- **Don't** comunicar un estado solo con color, ni poner el texto del estado en verde, ámbar o rojo sobre tenue.
- **Don't** usar sombras negras o desplazadas en duro; las sombras son difusas y teñidas de asfalto.
- **Don't** doblar las líneas de ruta en diagonal o en curva.
- **Don't** copiar logos, colores, tipografías, fotos ni textos de los referentes retail.
- **Don't** fijar colores fuera de los tokens (slate, gray, hex sueltos) en superficies nuevas.
- **Don't** reemplazar la marca del minimarket por el azul por defecto en su panel o su tienda.

### Marca por minimarket
`--brand` y `--brand-foreground` cambian por tienda: botón principal, enlaces, foco, franja del riel y de letreros sin sede, monograma, selección, barra de carga, cabecera y portada de la tienda online, botón de cobrar. No cambian: neutros, asfalto, amarillo "ahora", tintas de ruta, colores de estado, tipografía, radios, espaciado. El servidor oscurece la marca hasta 3:1 sobre blanco y elige el texto encima por contraste; la paleta sugerida en Ajustes > Marca trae diez colores de partida.
