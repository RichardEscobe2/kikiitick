<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SolicitudDocumento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SolicitudDocumento */
final class DocumentoResource extends JsonResource
{
    /** Nunca expone la ruta interna del archivo: se descarga con un enlace firmado. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo,
            'nombre_original' => $this->nombre_original,
            'mime' => $this->mime,
            'tamano_bytes' => $this->tamano_bytes,
            'estatus' => $this->estatus,
            'motivo_rechazo' => $this->motivo_rechazo,
            'verificado_at' => $this->verificado_at?->toIso8601String(),
            'revisado_at' => $this->revisado_at?->toIso8601String(),
            'subido_por' => $this->subido_por,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
