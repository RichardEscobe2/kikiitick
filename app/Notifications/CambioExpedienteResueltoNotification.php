<?php

declare(strict_types=1);

namespace App\Notifications;

class CambioExpedienteResueltoNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly bool $aprobado, protected readonly string $motivo)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'cambio_expediente_resuelto';
    }

    public function titulo(): string
    {
        return $this->aprobado ? 'Aprobamos el cambio de tu expediente' : 'No aprobamos el cambio de tu expediente';
    }

    public function mensaje(): string
    {
        return $this->aprobado ? 'El cambio ya está vigente.' : 'Se conserva la información anterior. Motivo: '.$this->motivo;
    }

    public function ruta(): string
    {
        return '/perfil';
    }

    public function accion(): string
    {
        return 'Ver mi perfil';
    }
}
