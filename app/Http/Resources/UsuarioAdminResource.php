<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Usuario de la consola del administrador: el de `UserResource` más `protegido` (RN-23), que decide el SERVIDOR para que
 * la interfaz solo oculte lo que la API ya prohíbe.
 *
 * @mixin User
 */
final class UsuarioAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return (new UserResource($this->resource))->toArray($request) + ['protegido' => $this->esAdministradorProtegido()];
    }
}
