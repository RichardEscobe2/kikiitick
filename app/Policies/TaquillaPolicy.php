<?php

namespace App\Policies;

use App\Models\Taquilla;
use App\Models\User;
use App\Policies\Concerns\ResuelveDuenoDeRecinto;

class TaquillaPolicy
{
    use ResuelveDuenoDeRecinto;

    public function view(User $user, Taquilla $taquilla): bool
    {
        return $this->gestionaRecinto($user, $taquilla->teatro_id);
    }

    public function update(User $user, Taquilla $taquilla): bool
    {
        return $this->view($user, $taquilla);
    }

    public function delete(User $user, Taquilla $taquilla): bool
    {
        return $this->view($user, $taquilla);
    }

    /** Cuenta de cajero: solo el organizador que lo emplea (o un admin). Se invoca con `[Taquilla::class, $cajero]`. */
    public function gestionarCajero(User $user, User $cajero): bool
    {
        return $user->esAdmin()
            || ($user->esOrganizadorAprobado() && $cajero->organizador_padre_id !== null && (int) $cajero->organizador_padre_id === $user->id);
    }
}
