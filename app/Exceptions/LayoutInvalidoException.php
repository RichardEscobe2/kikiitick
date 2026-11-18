<?php

namespace App\Exceptions;

use Exception;

/** El plano propuesto incumple las reglas del recinto (escenario, asientos, aforo, estructura…). Mapea a HTTP 422. */
class LayoutInvalidoException extends Exception
{
    /** @param array<int,string> $errores */
    public function __construct(public readonly array $errores)
    {
        parent::__construct($errores[0] ?? 'El layout no es válido.');
    }
}
