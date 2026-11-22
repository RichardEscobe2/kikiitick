<?php

declare(strict_types=1);

namespace App\Notifications;

class DocumentoResubidoNotification extends NotificacionSolicitud
{
    public function __construct(int $solicitudId, protected readonly string $solicitante, protected readonly string $documento)
    {
        parent::__construct($solicitudId);
    }

    public function tipo(): string
    {
        return 'documento_resubido';
    }

    public function titulo(): string
    {
        return 'Un solicitante resubió un documento';
    }

    public function mensaje(): string
    {
        return $this->solicitante.' resubió su '.$this->documento.' (solicitud #'.$this->solicitudId.').';
    }

    public function ruta(): string
    {
        return '/admin/solicitudes/'.$this->solicitudId;
    }

    public function accion(): string
    {
        return 'Revisar';
    }

    public function via(object $notifiable): array
    {
        return ['database']; // solo la campana: no vale un correo por cada archivo resubido
    }
}
