<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** CLABE interbancaria: 18 dígitos con dígito verificador (pesos 3-7-1, Banxico). Misma lógica en el cliente: `utils/clabe.js`. */
class ClabeInterbancaria implements ValidationRule
{
    public const PESOS = [3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7];

    public static function esValida(string $clabe): bool
    {
        if (! preg_match('/^\d{18}$/', $clabe)) {
            return false;
        }

        $suma = 0;
        foreach (self::PESOS as $i => $peso) {
            $suma += ((int) $clabe[$i] * $peso) % 10;
        }

        return (10 - ($suma % 10)) % 10 === (int) $clabe[17];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::esValida(preg_replace('/\s+/', '', $value))) {
            $fail('La CLABE debe tener 18 dígitos y un dígito verificador válido.');
        }
    }
}
