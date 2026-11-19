<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Usuario para el panel de administración: nunca expone contraseña ni códigos de verificación.
 *
 * @mixin User
 */
final class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'correo' => $this->correo,
            'telefono' => $this->telefono,
            'rol' => $this->rol,
            'estatus_organizador' => $this->estatus_organizador,
            'correo_verificado' => $this->correo_verificado_at !== null,
            'organizador_padre_id' => $this->organizador_padre_id,
            'taquilla' => $this->whenLoaded('taquilla', fn () => $this->taquilla ? ['id' => $this->taquilla->id, 'nombre' => $this->taquilla->nombre] : null),
            'created_at' => $this->created_at ? Carbon::parse($this->created_at)->toIso8601String() : null,
        ];
    }
}
