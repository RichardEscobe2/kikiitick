<?php

return [
    /*
    | Códigos de seguridad para acciones sensibles: auto (solo si hay canal real), obligatorio o desactivado.
    | Cambiar la contraseña lo exige siempre, sin importar este valor.
    */
    'otp' => env('KIKITICK_OTP', 'auto'),

    /*
    | Segundo factor al iniciar sesión para administradores y organizadores (código de 6 dígitos por correo y Telegram):
    | auto (se exige en producción), obligatorio o desactivado. «desactivado» es la salida de emergencia si el correo falla.
    */
    'segundo_factor' => env('KIKITICK_SEGUNDO_FACTOR', 'auto'),

    /*
    | Exigir que el dominio de cada correo capturado tenga registro MX (consulta DNS). En `testing` no se usa la red.
    */
    // Contraseñas de las cuentas que crean los sembradores (App\Support\ClaveDeSiembra). Nunca en Git.
    'siembra' => [
        'clave_inicial' => env('KIKITICK_CLAVE_INICIAL'), // se ignora en producción
        'claves' => array_combine(
            $cuentas = ['admin', 'organizador', 'taquilla', 'cliente', 'acceso', 'organizador2', 'taquilla2', 'taquilla3', 'acceso2'],
            array_map(fn (string $c) => env('KIKITICK_CLAVE_'.strtoupper($c)), $cuentas),
        ),
    ],

    'verificar_mx' => filter_var(env('KIKITICK_VERIFICAR_MX', env('APP_ENV') !== 'testing'), FILTER_VALIDATE_BOOL),

    /*
    | Horas naturales que KikiiTick se compromete a tardar en cotizar una solicitud (SLA que ve el admin).
    */
    'sla_cotizacion_horas' => (int) env('KIKITICK_SLA_COTIZACION_HORAS', 24),

    /*
    | Días de vigencia de una cotización si el admin no indica otro valor.
    */
    'vigencia_cotizacion_dias' => (int) env('KIKITICK_VIGENCIA_COTIZACION_DIAS', 15),

    /*
    | IVA que se muestra sobre la renta anual en cotizaciones.
    */
    'iva' => 0.16,

    /*
    | RN-21: comisión de la plataforma por boleto, en PORCENTAJE del precio. Una sola definición para el cotizador,
    | el servidor y el catálogo público (`/api/catalogos` → `reglas`).
    */
    'comision_defecto' => (float) env('KIKITICK_COMISION_DEFECTO', 6),
    'comision_maxima' => (float) env('KIKITICK_COMISION_MAXIMA', 12),

    /*
    | RN-22: vigencia del contrato en MESES (no confundir con los días de vigencia de la cotización).
    */
    'contrato_meses_defecto' => 12,
    'contrato_meses_maximo' => 30,

    /*
    | RN-28: versión de los Términos y Condiciones del Contrato de Servicio que se aceptan al firmar.
    */
    'terminos_version' => env('KIKITICK_TERMINOS_VERSION', '2026-11'),

    /*
    | Cuenta de la plataforma que recibe el pago de la suscripción: prellena el cotizador (editable por cotización).
    */
    'pago' => [
        'banco' => env('KIKITICK_PAGO_BANCO', ''),
        'beneficiario' => env('KIKITICK_PAGO_BENEFICIARIO', 'KikiiTick'),
        'clabe' => env('KIKITICK_PAGO_CLABE', ''),
    ],

    /*
    | Zona horaria del NEGOCIO. La aplicación y la base guardan instantes en UTC; esta zona define qué es «un día» (cortes,
    | indicadores, auditoría, suscripciones) y cómo se interpreta `eventos.fecha_hora`, que guarda la hora local del recinto
    | tal como la teclea el organizador. El navegador la espeja en `resources/js/utils/zona.js`.
    */
    'zona_horaria' => env('KIKITICK_ZONA_HORARIA', 'America/Mexico_City'),
    'evento_duracion_defecto_minutos' => 180,
    'evento_margen_cierre_minutos' => 360,

    /*
    | Anti-acaparamiento: veces seguidas que una persona puede apartar la misma butaca sin comprarla, y descanso después.
    */
    'apartados_por_butaca' => (int) env('KIKITICK_APARTADOS_POR_BUTACA', 2),
    'enfriamiento_apartado_minutos' => (int) env('KIKITICK_ENFRIAMIENTO_APARTADO_MINUTOS', 15),

    /*
    | Pago en efectivo (OXXO): horas de apartado y anticipación mínima respecto al evento para ofrecerlo.
    */
    'efectivo_horas' => (int) env('KIKITICK_EFECTIVO_HORAS', 12),
    'efectivo_cierre_horas_antes' => (int) env('KIKITICK_EFECTIVO_CIERRE_HORAS', 24),

    /*
    | Datos del responsable para el aviso de privacidad (`/privacidad`). Mientras falten, la página lo dice: no se inventan.
    */
    'privacidad' => [
        'responsable' => env('KIKITICK_RESPONSABLE', ''),
        'domicilio' => env('KIKITICK_RESPONSABLE_DOMICILIO', ''),
        'correo' => env('KIKITICK_PRIVACIDAD_CORREO', ''),
    ],

    // Nombres de host adicionales al de APP_URL que se aceptan en producción (separados por comas).
    'hosts_adicionales' => env('KIKITICK_HOSTS', ''),
    'api_autenticada_por_minuto' => (int) env('API_AUTENTICADA_POR_MINUTO', 300),

    // Peticiones por minuto del límite estándar de la API (por usuario, o por IP sin sesión). Las pruebas E2E lo suben.
    'api_throttle_por_minuto' => (int) env('API_THROTTLE_POR_MINUTO', 120),   // API general autenticada
    // Fase 3 (seguridad): reserva/compra por usuario y escaneo de QR por escáner, por minuto.
    // Login/registro por IP y por IP+correo: 5 en producción, 20 fuera (se puede fijar con AUTH_THROTTLE_POR_MINUTO).
    'auth_throttle_por_minuto' => (int) env('AUTH_THROTTLE_POR_MINUTO', env('APP_ENV') === 'production' ? 5 : 10),
    'checkout_throttle_por_minuto' => (int) env('CHECKOUT_THROTTLE_POR_MINUTO', 15),
    'acceso_throttle_por_minuto' => (int) env('ACCESO_THROTTLE_POR_MINUTO', 60),

    // Tope de tamaño de petición (middleware EnforcePayloadLimits, 413): JSON/API normal y multipart de documentos/portadas.
    'payload_max_json_bytes' => (int) env('PAYLOAD_MAX_JSON_BYTES', 1024 * 1024),
    'payload_max_multipart_bytes' => (int) env('PAYLOAD_MAX_MULTIPART_BYTES', 12 * 1024 * 1024),
];
