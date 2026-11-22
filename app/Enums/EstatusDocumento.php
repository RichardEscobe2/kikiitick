<?php

declare(strict_types=1);

namespace App\Enums;

/** Revisión de un documento del expediente (`solicitud_documentos.estatus`). */
enum EstatusDocumento: string
{
    case Pendiente = 'pendiente';
    case Verificado = 'verificado';
    case Rechazado = 'rechazado';
}
