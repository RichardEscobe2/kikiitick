<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base de las notificaciones de la contratación B2B (T-01 · RF-25): correo + campana de la plataforma, en cola y
 * SOLO después del commit (si la transacción se revierte no se envía nada). Cada subclase define el texto.
 */
abstract class NotificacionSolicitud extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * `$solicitudId` NO es `readonly` a propósito: al restaurar el trabajo de la cola, `SerializesModels` asigna las
     * propiedades desde la subclase y PHP 8.3 no permite inicializar así un `readonly` heredado.
     */
    public function __construct(protected int $solicitudId)
    {
        $this->afterCommit(); // solo se encola cuando la transacción en curso confirma
    }

    abstract public function tipo(): string;

    abstract public function titulo(): string;

    abstract public function mensaje(): string;

    /** Ruta del frontend a la que lleva el aviso. */
    abstract public function ruta(): string;

    /** Texto del botón del correo. */
    public function accion(): string
    {
        return 'Ver mi solicitud';
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->titulo())
            ->greeting('Hola '.($notifiable->nombre ?? ''))
            ->line($this->mensaje())
            ->action($this->accion(), FrontendUrl::para($this->ruta()));
    }

    /** @return array<string,mixed> lo que guarda la campana */
    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => $this->tipo(),
            'titulo' => $this->titulo(),
            'mensaje' => $this->mensaje(),
            'url' => $this->ruta(),
            'solicitud_id' => $this->solicitudId,
        ];
    }
}
