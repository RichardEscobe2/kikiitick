<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Aquí defines qué orígenes (dominios), métodos y encabezados pueden
    | realizar peticiones a tu backend Laravel desde el navegador.
    |
    */

    // Rutas de Laravel expuestas a CORS (API, ruta CSRF de Sanctum, y login/logout
    // por si alguna vez se exponen fuera del prefijo /api/*)
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'logout'],

    // Permite los métodos HTTP estándar (GET, POST, PUT, DELETE, OPTIONS)
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    // 🛡️ DOMINIOS PERMITIDOS
    // Solo estas URLs tendrán permiso para consumir tu API.
    // 🛡️ Con `supports_credentials` jamás se usa `*`. En PRODUCCIÓN solo el dominio propio (APP_URL / CORS_ALLOWED_ORIGINS);
    // los orígenes de desarrollo (Vite, php artisan serve, túneles ngrok) existen únicamente fuera de producción.
    'allowed_origins' => array_values(array_unique(array_filter(array_merge(
        env('APP_ENV') === 'production' ? [] : [
            'http://localhost:5173', 'http://127.0.0.1:5173', 'http://localhost:8000', 'http://127.0.0.1:8000',
        ],
        // Solo dominios que realmente son nuestros: un nombre que no se posee no se autoriza.
        [env('APP_URL')],
        array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))),
    )))),

    'allowed_origins_patterns' => env('APP_ENV') === 'production' ? [] : [
        '#^https://.*\.ngrok-free\.dev$#',
        '#^https?://localhost(:\d+)?$#',
        '#^https?://127\.0\.0\.1(:\d+)?$#',
    ],

    'allowed_headers' => ['Accept', 'Content-Type', 'Origin', 'X-Requested-With', 'X-XSRF-TOKEN', 'X-CSRF-TOKEN', 'Authorization'],

    'exposed_headers' => [],

    'max_age' => 0,

    // 🔒 VITAL PARA SANCTUM: Permite el envío de Cookies y credenciales HTTP
    'supports_credentials' => true,

];
