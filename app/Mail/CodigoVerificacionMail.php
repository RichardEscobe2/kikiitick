<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CodigoVerificacionMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  string  $proposito  `acceso` (registro y recuperación), `contrasena` o `expediente` */
    public function __construct(public string $codigo, public string $proposito = 'acceso') {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: match ($this->proposito) {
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
