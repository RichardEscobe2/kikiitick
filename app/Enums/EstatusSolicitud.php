<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Ciclo de vida de `solicitudes_organizador.estatus`. Las transiciones replican las que
 * SolicitudOrganizadorService ya exige con exigirEstado(); aquí viven en un solo lugar.
 */
enum EstatusSolicitud: string
{
    case PendienteCotizacion = 'pendiente_cotizacion';
    case Cotizada = 'cotizada';
    case EnEsperaPago = 'en_espera_pago';
    case Aprobada = 'aprobada';
    case Rechazada = 'rechazada';

    /** @return array<int,self> estados con la solicitud todavía en curso */
    public static function abiertas(): array
    {
        return [self::PendienteCotizacion, self::Cotizada, self::EnEsperaPago];
    }

    public function esFinal(): bool
    {
        return in_array($this, [self::Aprobada, self::Rechazada], true);
    }

    public function puedePasarA(self $destino): bool
    {
        return match ($this) {
            self::PendienteCotizacion => in_array($destino, [self::Cotizada, self::Rechazada], true),
            self::Cotizada => in_array($destino, [self::Cotizada, self::EnEsperaPago, self::Rechazada], true),
            self::EnEsperaPago => in_array($destino, [self::Aprobada, self::Rechazada], true),
            self::Aprobada, self::Rechazada => false,
        };
    }
}
