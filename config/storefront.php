<?php

/*
 * Reglas de la tienda online (storefront público). Valores por sucursal y por minimarket llegarán
 * con tenant_settings (docs/02-modelo-de-datos.md); mientras tanto, configuración global.
 */
return [

    // Un pedido online reserva stock al crearse. Si nadie lo aprueba en este tiempo, expira y el stock
    // vuelve al catálogo (comando storefront:expire-pending, cada 5 minutos). Evita que alguien agote
    // el catálogo con pedidos que nunca paga (S-H12).
    'pending_order_ttl_minutes' => (int) env('STOREFRONT_PENDING_TTL_MINUTES', 120),

    // Límites por pedido.
    'max_lines_per_order' => (int) env('STOREFRONT_MAX_LINES', 50),
    'max_quantity_per_product' => (int) env('STOREFRONT_MAX_QUANTITY', 50),

    // Pedidos por IP. Los pedidos online son pocos por persona: un ritmo mayor es abuso.
    'rate_limit' => [
        'per_minute' => (int) env('STOREFRONT_CHECKOUT_PER_MINUTE', 5),
        'per_hour' => (int) env('STOREFRONT_CHECKOUT_PER_HOUR', 20),
    ],

    // Delivery. La distancia la indica hoy el cliente; el servidor la acota (S-M11). El cálculo real
    // con coordenadas de la sucursal y del cliente llega con las zonas de delivery (Fase 5).
    'delivery' => [
        'base_fee' => (float) env('STOREFRONT_DELIVERY_BASE_FEE', 0),
        'fee_per_km' => (float) env('STOREFRONT_DELIVERY_FEE_PER_KM', 0.50),
        'min_km' => (float) env('STOREFRONT_DELIVERY_MIN_KM', 1),
        'max_km' => (float) env('STOREFRONT_DELIVERY_MAX_KM', 15),
    ],

    // Capturas de pago (Yape/Plin): disco privado, servidas solo al personal autorizado (S-L1).
    'payment_capture_disk' => env('STOREFRONT_PAYMENT_CAPTURE_DISK', 'local'),
];
