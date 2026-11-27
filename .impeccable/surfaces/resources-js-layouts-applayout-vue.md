---
version: 1
slug: "resources-js-layouts-applayout-vue"
primary_target: "resources/js/layouts/AppLayout.vue"
related_targets: ["resources/js/pages/Dashboard.vue","resources/js/pages/sales/index.vue","resources/js/pages/cash/Index.vue"]
---

# Panel del minimarket (app shell, tableros por rol, caja, inventario)

Mode: Operate. Audience: cajeros con poca experiencia digital, dueños y gerencia desde el celular, logística. Job: vender rápido, cuadrar la caja, saber si se gana, mover stock entre sedes. Constraints: controles estándar de la web (shadcn-vue), marca de cada minimarket como color primario, contenido a ancho completo, responsive (PC con lector + celular/tablet).

## Direction contract

FORM: Letrero de ruta (letreros de destino de las combis limeñas), seed:d6abe0b7e17af264.
THESIS: El negocio se lee como rutas: cada sede es una ruta con su color fijo y el día de la caja es un recorrido con paradas (apertura, ventas, gastos, cierre). Rechaza el panel gris de tarjetas idénticas con un acento.
OWN-WORLD: Fondo blanco frío; riel lateral en tinta asfalto (casi negro azulado) con la marca del minimarket como franja; seis tintas de ruta (rojo, amarillo, verde, azul, naranja, morado) asignadas a las sedes y usadas igual en chips, series de gráficos y transferencias. Títulos de área como letreros: condensada de señalética, mayúsculas, sobre franja de color; cuerpo en grotesca de señalética; cifras tabulares.
FIRST VIEWPORT: Riel con navegación por tareas (Vender, Caja, Stock, Compras, Personas, Reportes); arriba la cifra que importa al rol (ganancia de hoy, ¿la caja cuadra?) a escala de cartel; debajo "Ruta del día" y las sedes como letreros con su estado.
SIGNATURE: La ruta del día: línea horizontal con paradas a 0°/90°, cada parada con hora, monto y estado; la parada actual en el color reservado "ahora"; anulado se estampa ANULADA, no desaparece.
RAISES: (góndola) la cifra principal de cada área se lee a dos metros; (tránsito) las líneas solo doblan a 90°; (orientación) un color reservado para "ahora"; (boleto) los estados anulados se estampan; (léxico) las listas dicen qué rango muestran; (retícula) todo alinea a una retícula de 4 px.
VERDICTS: exposición declinada; léxico declinada; mapa de tránsito competitiva; orientación declinada; boleto aéreo competitiva; retícula Crouwel declinada.
