<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sale por la cola `urgente` (nunca dentro de la petición). El trabajo va CIFRADO: lleva el código en claro.
 */
class CodigoVerificacionMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 20];

    /** @param  string  $proposito  `acceso` (registro y recuperación), `sesion` (segundo factor), `contrasena` o `expediente` */
    public function __construct(public string $codigo, public string $proposito = 'acceso')
    {
        $this->onQueue('urgente');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: match ($this->proposito) {
                'sesion' => 'Código para iniciar sesión - KikiiTick',
                'contrasena' => 'Código para cambiar tu contraseña - KikiiTick',
                'expediente' => 'Código para actualizar tu expediente - KikiiTick',
                default => 'Tu código de verificación - KikiiTick',
            },
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.codigo_verificacion',
        );
    }
}
