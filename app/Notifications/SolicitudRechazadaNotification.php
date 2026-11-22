<?php

declare(strict_types=1);

namespace App\Notifications;

class SolicitudRechazadaNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly string $motivo)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'solicitud_rechazada';
    }

    public function titulo(): string
    {
        return 'Tu solicitud de organizador no continuó';
    }

    public function mensaje(): string
    {
        return 'Motivo: '.$this->motivo;
    }

    public function ruta(): string
    {
        return '/solicitud/nueva';
    }

    public function accion(): string
    {
        return 'Volver a aplicar';
    }
}
