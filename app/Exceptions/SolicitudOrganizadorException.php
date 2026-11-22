<?php

namespace App\Exceptions;

use Exception;

/**
 * Falla esperada del flujo de contratación SaaS (transición de estado inválida, plano inválido, etc.).
 * El mensaje es seguro para mostrarse y `$status` es el código HTTP; `$errores` alimenta el formato de validación.
 */
class SolicitudOrganizadorException extends Exception
{
    /**
     * @param  array<string, array<int,string>>  $errores
     * @param  array<string, mixed>  $extra  claves adicionales para el cuerpo de la respuesta (p. ej. `solicitud_id`)
     */
    public function __construct(string $message, public readonly int $status = 422, public readonly array $errores = [], public readonly array $extra = [])
    {
        parent::__construct($message);
    }
}
