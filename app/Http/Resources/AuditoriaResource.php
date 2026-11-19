<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AuditoriaEvento;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditoriaEvento */
final class AuditoriaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ocurrido_en' => $this->ocurrido_en->toIso8601String(),
            'nivel' => $this->nivel,
            'categoria' => $this->categoria,
            'categoria_etiqueta' => AuditoriaService::etiqueta($this->categoria),
            'accion' => $this->accion,
            'usuario' => $this->whenLoaded('usuario', fn () => $this->usuario ? [
                'id' => $this->usuario->id, 'nombre' => $this->usuario->nombre, 'correo' => $this->usuario->correo,
            ] : null),
            'rol' => $this->rol,
            'ip' => $this->ip,
            'entidad_tipo' => $this->entidad_tipo,
            'entidad_id' => $this->entidad_id,
            'contexto' => $this->contexto,
        ];
    }
}
