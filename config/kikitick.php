<?php

return [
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

    // Peticiones por minuto del límite estándar de la API (por usuario, o por IP sin sesión). Las pruebas E2E lo suben.
    'api_throttle_por_minuto' => (int) env('API_THROTTLE_POR_MINUTO', 60),
    // Fase 3 (seguridad): reserva/compra por usuario y escaneo de QR por escáner, por minuto.
    // Login/registro por IP y por IP+correo: 5 en producción, 20 fuera (se puede fijar con AUTH_THROTTLE_POR_MINUTO).
    'auth_throttle_por_minuto' => (int) env('AUTH_THROTTLE_POR_MINUTO', env('APP_ENV') === 'production' ? 5 : 20),
    'checkout_throttle_por_minuto' => (int) env('CHECKOUT_THROTTLE_POR_MINUTO', 30),
    'acceso_throttle_por_minuto' => (int) env('ACCESO_THROTTLE_POR_MINUTO', 120),
];
