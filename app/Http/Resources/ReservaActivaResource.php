<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Reserva vigente de un usuario (`CompraService::reservaVigenteDe`): lo mínimo para el banner global y para retomar el pago. */
final class ReservaActivaResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            'evento_id' => $r['evento']->id,
            'evento_titulo' => $r['evento']->titulo,
            'asientos' => $r['asientos'],
            'expira_en' => $r['expira_en']->toIso8601String(),
            'segundos_restantes' => $r['segundos_restantes'],
            'efectivo' => [
                'disponible' => $r['sin_efectivo'] === null,
                'codigo' => $r['sin_efectivo']['codigo'] ?? null,
                'motivo' => $r['sin_efectivo']['mensaje'] ?? null,
                'horas' => (int) config('kikitick.efectivo_horas'),
            ],
        ];
    }
}
