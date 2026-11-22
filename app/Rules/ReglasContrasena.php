<?php

declare(strict_types=1);

namespace App\Rules;

use Illuminate\Validation\Rules\Password;

/**
 * Política de contraseñas de KikiiTick: 8+ caracteres con mayúscula, minúscula, número y símbolo.
 * Una sola definición para registro, restablecimiento, cambio propio y cambio por un administrador;
 * el cliente la refleja con `requisitosContrasena` (useSaneoFormulario.js).
 */
final class ReglasContrasena
{
    public const MENSAJE = 'La contraseña debe tener al menos 8 caracteres, con mayúscula, minúscula, un número y un carácter especial.';

    /** @return array<int, Password> */
    public static function reglas(): array
    {
        return [Password::min(8)->max(128)->mixedCase()->numbers()->symbols()];
    }

    /** @return array<string,string> mensajes en español para las reglas de `Password` */
    public static function mensajes(string $campo = 'contrasena'): array
    {
        return [
            "{$campo}.min" => self::MENSAJE,
            "{$campo}.max" => 'La contraseña no puede tener más de 128 caracteres.',
            "{$campo}.mixed" => self::MENSAJE,
            "{$campo}.numbers" => self::MENSAJE,
            "{$campo}.symbols" => self::MENSAJE,
        ];
    }
}
