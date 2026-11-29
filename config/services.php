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

    // Bot para verificar teléfonos y enviar códigos sin costo. Sin token: simulado fuera de producción.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
        // Firma secreta de "Tus integraciones" > Webhooks, usada para validar que las
        // notificaciones a /api/pagos/webhook realmente provienen de Mercado Pago.
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        // Prefijo de `external_reference`, ÚNICO por instalación que comparta la cuenta (p. ej. «prod-», «local-»).
        // Vacío = se deriva de APP_ENV.
        'reference_prefix' => env('MERCADOPAGO_REFERENCE_PREFIX', ''),
        // Las órdenes creadas antes de este instante se enviaron con la referencia numérica y aún se aceptan así
        // (siempre con fecha y monto verificados). Vacío = no se acepta ninguna referencia sin prefijo.
        'reference_legacy_until' => env('MERCADOPAGO_REFERENCE_LEGACY_UNTIL', '2026-12-05T00:00:00Z'),
    ],

];
