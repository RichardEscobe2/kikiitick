<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\User;

class UserPolicy
{
    /** RN-23: nadie elimina a un administrador (ni a sí mismo). */
    public function eliminar(User $actor, User $objetivo): bool
    {
        return $actor->esAdmin() && ! $objetivo->esAdministradorProtegido();
    }

    /** RN-23: un administrador no se degrada de rol. Convertir a otro usuario EN admin sí está permitido. */
    public function cambiarRol(User $actor, User $objetivo): bool
    {
        return $actor->esAdmin() && ! $objetivo->esAdministradorProtegido();
    }

    /** RN-23: restablecer la contraseña de un administrador sería tomar su cuenta; el admin cambia la suya desde su perfil. */
    public function restablecerContrasena(User $actor, User $objetivo): bool
    {
        return $actor->esAdmin() && ! $objetivo->esAdministradorProtegido();
    }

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
