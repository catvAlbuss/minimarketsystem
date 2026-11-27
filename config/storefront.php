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
    // Si el cliente informó su pago (captura Y número de operación), la tienda tiene más tiempo para
    // revisarlo: un pedido pagado no debe expirar porque nadie lo vio a tiempo.
    'pending_with_payment_ttl_minutes' => (int) env('STOREFRONT_PENDING_WITH_PAYMENT_TTL_MINUTES', 1440),

    // Parte máxima del inventario de cada producto que pueden apartar los pedidos online pendientes.
    // La caja y la web venden del mismo stock: con 0.5, la tienda física siempre conserva al menos la
    // mitad aunque alguien haga pedidos grandes que nunca paga (A1, auditoría de cierre).
    'max_pending_share' => (float) env('STOREFRONT_MAX_PENDING_SHARE', 0.5),

    // Unidades que una misma IP puede tener apartadas en pedidos pendientes, sumando todos los
    // productos: frena a quien bloquea la web con muchos pedidos sin pagar (M1).
    'max_pending_units_per_ip' => (int) env('STOREFRONT_MAX_PENDING_UNITS_PER_IP', 60),

    // Capturas de pago de pedidos expirados: se conservan como evidencia para reembolsos y se borran
    // pasado este plazo.
    'expired_capture_retention_days' => (int) env('STOREFRONT_EXPIRED_CAPTURE_RETENTION_DAYS', 30),
    'payment_capture_max_kb' => (int) env('STOREFRONT_PAYMENT_CAPTURE_MAX_KB', 2048),

    // En producción el checkout público exige CAPTCHA (Turnstile). Desactivarlo debe ser explícito.
    'require_captcha_in_production' => (bool) env('STOREFRONT_REQUIRE_CAPTCHA', true),

    // Límites por pedido.
    'max_lines_per_order' => (int) env('STOREFRONT_MAX_LINES', 30),
    'max_quantity_per_product' => (int) env('STOREFRONT_MAX_QUANTITY', 20),

    // Pedidos por IP. Los pedidos online son pocos por persona: un ritmo mayor es abuso.
    'rate_limit' => [
        'per_minute' => (int) env('STOREFRONT_CHECKOUT_PER_MINUTE', 5),
        'per_hour' => (int) env('STOREFRONT_CHECKOUT_PER_HOUR', 20),
    ],

    // Delivery (S-M11). Si la sucursal tiene ubicación y el cliente comparte la suya, el servidor calcula
    // la distancia y la del navegador se ignora. Si no, se acepta la distancia indicada, dentro de límites.
    'delivery' => [
        'base_fee' => (float) env('STOREFRONT_DELIVERY_BASE_FEE', 0),
        'fee_per_km' => (float) env('STOREFRONT_DELIVERY_FEE_PER_KM', 0.50),
        'min_km' => (float) env('STOREFRONT_DELIVERY_MIN_KM', 1),
        'max_km' => (float) env('STOREFRONT_DELIVERY_MAX_KM', 15),
        // Recorrido por calles ≈ línea recta × factor (zona urbana). Solo con ubicación de sucursal y cliente.
        'road_factor' => (float) env('STOREFRONT_DELIVERY_ROAD_FACTOR', 1.3),
    ],

    // Capturas de pago (Yape/Plin): disco privado, servidas solo al personal autorizado (S-L1).
    'payment_capture_disk' => env('STOREFRONT_PAYMENT_CAPTURE_DISK', 'local'),
];
