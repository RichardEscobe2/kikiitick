<?php

/*
| Catálogos fiscales usados al capturar datos de facturación. Son un SUBCONJUNTO de los catálogos del SAT:
| solo las claves que la interfaz ofrece hoy. Ampliarlos es agregar una línea; la validación los toma de aquí.
*/
return [
    'regimenes_fiscales' => [
        '601' => 'General de Ley Personas Morales',
        '603' => 'Personas Morales con Fines no Lucrativos',
        '605' => 'Sueldos y Salarios e Ingresos Asimilados a Salarios',
        '612' => 'Personas Físicas con Actividades Empresariales y Profesionales',
        '626' => 'Régimen Simplificado de Confianza',
    ],

    'usos_cfdi' => [
        'G03' => 'Gastos en general',
        'S01' => 'Sin efectos fiscales',
        'D01' => 'Honorarios médicos, dentales y gastos hospitalarios',
        'CP01' => 'Pagos',
    ],
];
