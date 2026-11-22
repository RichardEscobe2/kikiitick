<?php

namespace App\Exceptions;

use RuntimeException;

/** Mercado Pago no tiene credenciales configuradas: se falla antes de crear nada, nunca con un token vacío. */
class PagoNoConfiguradoException extends RuntimeException
{
    public const CODIGO = 'pago_no_configurado';

    public function __construct(string $message = 'Falta MERCADOPAGO_ACCESS_TOKEN: el pago en línea no está configurado.')
    {
        parent::__construct($message);
    }
}
