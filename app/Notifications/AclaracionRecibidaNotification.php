<?php

declare(strict_types=1);

namespace App\Notifications;

class AclaracionRecibidaNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly string $autor, protected readonly string $extracto, protected readonly string $rutaDestino)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'aclaracion_recibida';
    }

    public function titulo(): string
    {
        return 'Tienes una aclaración nueva';
    }

    public function mensaje(): string
    {
        return $this->autor.' escribió en la solicitud #'.$this->solicitudId.': «'.$this->extracto.'»';
    }

    public function ruta(): string
    {
        return $this->rutaDestino;
    }

    public function accion(): string
    {
        return 'Responder';
    }
}
