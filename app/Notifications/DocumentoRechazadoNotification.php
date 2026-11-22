<?php

declare(strict_types=1);

namespace App\Notifications;

class DocumentoRechazadoNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly string $documento, protected readonly string $motivo)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'documento_rechazado';
    }

    public function titulo(): string
    {
        return 'Te devolvimos tu documento';
    }

    public function mensaje(): string
    {
        return 'Te devolvimos tu '.$this->documento.'. Motivo: '.$this->motivo;
    }

    public function ruta(): string
    {
        return '/mis-solicitudes/'.$this->solicitudId;
    }

    public function accion(): string
    {
        return 'Volver a subirlo';
    }
}
