<?php

declare(strict_types=1);

namespace App\Enums;

/** Tipos de archivo del expediente de una solicitud (`solicitud_documentos.tipo`). */
enum TipoDocumento: string
{
    case ConstanciaFiscal = 'constancia_fiscal';
    case IdentificacionOficial = 'identificacion_oficial';
    case ActaConstitutiva = 'acta_constitutiva';
    case Contrato = 'contrato';
    case ComprobantePago = 'comprobante_pago';
    case FirmaDigital = 'firma_digital';

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
