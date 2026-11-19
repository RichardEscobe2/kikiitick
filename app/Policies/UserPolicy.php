<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\User;

class UserPolicy
{
    /** Personal de puerta (`acceso`): lo gestiona el organizador que lo emplea o un admin. */
    public function gestionarPersonalAcceso(User $actor, User $persona): bool
    {
        if ($persona->rol !== Rol::Acceso->value) {
            return false;
        }

        return $actor->esAdmin()
            || ($actor->esOrganizadorAprobado() && (int) $persona->organizador_padre_id === $actor->id);
    }
}
