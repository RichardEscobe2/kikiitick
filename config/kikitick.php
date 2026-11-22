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

    // Peticiones por minuto del límite estándar de la API (por usuario, o por IP sin sesión). Las pruebas E2E lo suben.
    'api_throttle_por_minuto' => (int) env('API_THROTTLE_POR_MINUTO', 60),
];
