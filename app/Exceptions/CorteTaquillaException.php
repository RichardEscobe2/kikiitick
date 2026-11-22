<?php

namespace App\Exceptions;

use RuntimeException;

/** Error de negocio del corte de caja: lleva el código HTTP que debe responder el controlador. */
class CorteTaquillaException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly array $errores = [])
    {
        parent::__construct($message);
    }
}
