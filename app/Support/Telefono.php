<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Teléfonos en formato E.164. Se aceptan 10 dígitos (México) o un número internacional que empiece con «+».
 * El prefijo antiguo de móviles mexicanos (+52 1) se reduce a +52.
 */
final class Telefono
{
    public const MENSAJE = 'Escribe 10 dígitos o el número completo con su prefijo internacional (por ejemplo, +525512345678).';

    public static function normalizar(?string $numero): ?string
    {
        $limpio = (string) preg_replace('/[\s().-]/', '', (string) $numero);

        if (preg_match('/^\d{10}$/', $limpio)) {
            return '+52'.$limpio;
        }
        if (! preg_match('/^\+[1-9]\d{7,14}$/', $limpio)) {
            return null;
        }
        $limpio = (string) preg_replace('/^\+521(\d{10})$/', '+52$1', $limpio);

        // Un número de México lleva exactamente 10 dígitos después del +52.
        return str_starts_with($limpio, '+52') && ! preg_match('/^\+52\d{10}$/', $limpio) ? null : $limpio;
    }

    /** Número que comparte Telegram: siempre trae el prefijo del país, con o sin «+». */
    public static function deContacto(string $numero): ?string
    {
        return self::normalizar('+'.preg_replace('/\D/', '', $numero));
    }

    /** Huella para buscar un número sin guardarlo en claro (la columna `telefono` va cifrada). */
    public static function huella(string $e164): string
    {
        return hash_hmac('sha256', $e164, (string) config('app.key'));
    }

    /** «+52 ••• ••• 5678»: para mensajes que podría leer alguien que no es su dueño. */
    public static function enmascarar(string $e164): string
    {
        return substr($e164, 0, 3).' ••• ••• '.substr($e164, -4);
    }
}
