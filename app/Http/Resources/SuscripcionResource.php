<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Suscripcion;
use App\Services\SuscripcionService;
use App\Support\Negocio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Suscripcion */
final class SuscripcionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'monto_anual' => (float) $this->monto_anual,
            'comision_por_boleto' => (float) $this->comision_por_boleto,
            'comision_porcentaje' => (float) $this->comision_porcentaje,
            'meses_contrato' => $this->meses_contrato,
            'vigente_desde' => $this->vigente_desde->toDateString(),
            'vigente_hasta' => $this->vigente_hasta->toDateString(),
            // El estatus sale de la fecha, no del valor guardado (el comando diario puede ir un día atrasado).
            'estatus' => app(SuscripcionService::class)->estatusPara($this->vigente_hasta),
            'dias_restantes' => max(0, (int) Negocio::hoy()->diffInDays($this->vigente_hasta, false)),
            'recintos' => $this->whenLoaded('recintos', fn () => $this->recintos->map(fn ($t) => ['id' => $t->id, 'nombre' => $t->nombre])->values()),
        ];
    }
}
