<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al titular de que alguien está fallando su contraseña (como mucho uno por hora). */
class IntentosDeAccesoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    private const TITULO = 'Intentos fallidos de acceso a tu cuenta';

    private const MENSAJE = 'Hubo varios intentos fallidos de iniciar sesión en tu cuenta y la pausamos unos minutos. Si no fuiste tú, restablece tu contraseña.';

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(self::TITULO.' - KikiiTick')->greeting('Hola '.($notifiable->nombre ?? ''))
            ->line(self::MENSAJE)->action('Restablecer mi contraseña', FrontendUrl::para('/forgot-password'));
    }

    /** @return array<string,mixed> */
    public function toArray(object $notifiable): array
    {
        return ['tipo' => 'seguridad', 'titulo' => self::TITULO, 'mensaje' => self::MENSAJE, 'url' => '/perfil/seguridad'];
    }
}
