<?php

declare(strict_types=1);

namespace App\Notifications;

class CambioExpedienteNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly string $solicitante)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'cambio_expediente';
    }

    public function titulo(): string
    {
        return 'Cambio de expediente en revisión';
    }

    public function mensaje(): string
    {
        return $this->solicitante.' pidió un cambio en su expediente y espera tu revisión.';
    }

    public function ruta(): string
    {
        return '/admin/solicitudes';
    }

    public function accion(): string
    {
        return 'Revisar el cambio';
    }
}
