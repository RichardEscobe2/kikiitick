<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de dinero o de cancelación (reembolso, contracargo, evento cancelado): correo y campana, en cola y solo después
 * del commit. A un comprador de mostrador, que no tiene cuenta, se le avisa únicamente por correo.
 */
class AvisoDePago extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $tipo,
        public readonly string $titulo,
        public readonly string $mensaje,
        public readonly string $ruta,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $correo = (new MailMessage)
            ->subject($this->titulo)
            ->greeting('Hola '.($notifiable instanceof AnonymousNotifiable ? '' : ($notifiable->nombre ?? '')))
            ->line($this->mensaje);

        return $notifiable instanceof AnonymousNotifiable ? $correo : $correo->action('Ver en KikiiTick', FrontendUrl::para($this->ruta));
    }

    /** @return array<string,mixed> lo que guarda la campana */
    public function toArray(object $notifiable): array
    {
        return ['tipo' => $this->tipo, 'titulo' => $this->titulo, 'mensaje' => $this->mensaje, 'url' => $this->ruta];
    }
}
