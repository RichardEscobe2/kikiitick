<?php

namespace App\Policies;

use App\Models\Teatro;
use App\Models\User;
use App\Policies\Concerns\ResuelveDuenoDeRecinto;
use Illuminate\Auth\Access\Response;

class TeatroPolicy
{
    use ResuelveDuenoDeRecinto;

    public function viewAny(User $user): bool
    {
        return $user->esAdmin() || $user->esOrganizadorAprobado();
    }

    public function view(User $user, Teatro $teatro): bool
    {
        return $this->gestionaRecinto($user, $teatro->id);
    }

    /** Modelo SaaS: el organizador recibe sus recintos al aprobarse una solicitud; solo el admin los crea a mano. */
    public function create(User $user): Response
    {
        return $user->esAdmin()
            ? Response::allow()
            : Response::deny('Los organizadores no pueden crear recintos directamente. Envía una solicitud de ampliación de recintos.');
    }

    public function update(User $user, Teatro $teatro): bool
    {
        return $this->gestionaRecinto($user, $teatro->id);
    }

    public function delete(User $user, Teatro $teatro): bool
    {
        return $this->gestionaRecinto($user, $teatro->id);
    }

    /** Alta de eventos, taquillas o planos dentro de este recinto. */
    public function gestionarContenido(User $user, Teatro $teatro): bool
    {
        return $this->gestionaRecinto($user, $teatro->id);
    }
}
