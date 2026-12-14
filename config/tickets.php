<?php

/*
 * Tickets de venta (caja, correo y PDF).
 */
return [

    // Desglose «Op. gravada / IGV» en los tickets y en la caja. Oculto por ahora (decisión del 2026-12-14):
    // el total no cambia, porque el precio al público ya incluye el IGV. La venta sigue guardando su tasa.
    'show_igv' => (bool) env('TICKET_SHOW_IGV', false),
];
