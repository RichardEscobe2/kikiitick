<?php

namespace App\Exceptions;

use Exception;

/** Incumplimiento de una regla comercial del evento (422) o conflicto con ventas/reservas (409). */
class ConfiguracionComercialException extends Exception
{
    /** @param array<int,string> $errores @param array<string,mixed> $detalle */
    public function __construct(
        string $message,
        public readonly int $status = 422,
        public readonly array $errores = [],
        public readonly array $detalle = [],
    ) {
        parent::__construct($message);
    }
}
