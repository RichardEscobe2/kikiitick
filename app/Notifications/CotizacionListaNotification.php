<?php

declare(strict_types=1);

namespace App\Notifications;

class CotizacionListaNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly string $total, protected readonly string $vigenteHasta)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'cotizacion_lista';
    }

    public function titulo(): string
    {
        return 'Tu cotización está lista';
    }

    public function mensaje(): string
    {
        return 'Revisamos tu solicitud y ya tienes una cotización lista para aceptar: '.$this->total.' MXN con IVA, vigente hasta el '.$this->vigenteHasta.'.';
    }

    public function ruta(): string
    {
        return '/mis-solicitudes/'.$this->solicitudId;
    }

    public function accion(): string
    {
        return 'Ver mi cotización';
    }
}
