<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SolicitudRecinto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SolicitudRecinto */
final class SolicitudRecintoResource extends JsonResource
{
    private bool $conPlano = false;

    /** El plano (`layout_json`) solo viaja cuando se pide el detalle de una solicitud al solicitante. */
    public function conPlano(bool $si = true): self
    {
        $this->conPlano = $si;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'ubicacion' => $this->ubicacion,
            'ciudad' => $this->ciudad,
            'capacidad_declarada' => $this->capacidad_declarada,
            'filas' => $this->filas,
            'columnas' => $this->columnas,
            'tipo_escenario' => $this->tipo_escenario,
            'renta_anual_cotizada' => $this->renta_anual_cotizada !== null ? (float) $this->renta_anual_cotizada : null,
            'estatus_revision' => $this->estatus_revision,
            'motivo_rechazo' => $this->motivo_rechazo,
            'teatro_generado_id' => $this->teatro_generado_id,
            'layout_json' => $this->when($this->conPlano, $this->layout_json),
        ];
    }
}
