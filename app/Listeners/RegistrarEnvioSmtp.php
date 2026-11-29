<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;

/**
 * Deja constancia de que el servidor SMTP aceptó un correo. Solo se registra su línea de aceptación («250 2.0.0 …»):
 * la transcripción completa contiene la autenticación y las direcciones, y nunca se guarda.
 */
class RegistrarEnvioSmtp
{
    public function handle(MessageSent $evento): void
    {
        if ($respuesta = self::respuestaDeAceptacion($evento->sent->getSymfonySentMessage()->getDebug())) {
            Log::info('Correo aceptado por el servidor SMTP.', ['respuesta' => $respuesta]);
        }
    }

    public static function respuestaDeAceptacion(string $transcripcion): ?string
    {
        // La aceptación del mensaje es el último «250 2.0.0» que envía el servidor.
        return preg_match_all('/<\s*(250 2\.0\.0[^\r\n]*)/', $transcripcion, $m) ? trim((string) end($m[1])) : null;
    }
}
