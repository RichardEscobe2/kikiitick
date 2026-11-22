<?php

declare(strict_types=1);

namespace App\Notifications;

class CotizacionAceptadaNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly string $solicitante)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'cotizacion_aceptada';
    }

    public function titulo(): string
    {
        return 'Una cotización fue aceptada';
    }

    public function mensaje(): string
    {
        return $this->solicitante.' aceptó la cotización #'.$this->solicitudId.' con firma digital. Revisa la firma y la identificación antes de confirmar el pago.';
    }

    public function ruta(): string
    {
        return '/admin/solicitudes/'.$this->solicitudId;
    }

    public function accion(): string
    {
        return 'Abrir el expediente';
    }
}
