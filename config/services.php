<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // CAPTCHA del checkout público (Cloudflare Turnstile). Sin secret_key queda desactivado.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'apis_peru' => [
        'token' => env('APIS_PERU_TOKEN'),
    ],

    // Pasarela de cada minimarket (docs/14): "culqi" usa sus llaves; "fake" simula pagos para probar en
    // local sin cuenta (no se permite en producción).
    'culqi' => [
        'base_url' => env('CULQI_BASE_URL', 'https://api.culqi.com/v2'),
        'checkout_js' => env('CULQI_CHECKOUT_JS', 'https://js.culqi.com/checkout-js'),
    ],
    'payments_driver' => env('PAYMENTS_DRIVER', 'culqi'),

];
