<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** No se pudo entregar un código de seguridad (sin canal, fallo del proveedor o reenvío demasiado pronto). */
class CodigoSeguridadException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly int $status, public readonly string $codigo, public readonly ?int $reintentarEn = null)
    {
        parent::__construct($mensaje);
    }

    public function render(): JsonResponse
    {
        return response()->json(
            ['message' => $this->getMessage(), 'codigo' => $this->codigo],
            $this->status,
            $this->reintentarEn ? ['Retry-After' => (string) $this->reintentarEn] : [],
        );
    }
}
