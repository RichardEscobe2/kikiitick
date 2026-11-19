<?php

namespace App\Policies\Concerns;

use App\Models\Teatro;
use App\Models\User;

/** Regla común: el admin gestiona todo; un organizador aprobado solo lo de sus propios recintos. */
trait ResuelveDuenoDeRecinto
{
    protected function gestionaRecinto(User $user, ?int $teatroId): bool
    {
        if ($user->esAdmin()) {
            return true;
        }
        if (! $user->esOrganizadorAprobado() || ! $teatroId) {
            return false;
        }

        // withTrashed: un recinto archivado sigue siendo de su dueño (eventos y ventas históricas).
        return Teatro::withTrashed()->whereKey($teatroId)->value('usuario_id') === $user->id;
    }
}
