<?php

namespace App\Policies;

use App\Models\Evento;
use App\Models\User;
use App\Policies\Concerns\ResuelveDuenoDeRecinto;

class EventoPolicy
{
    use ResuelveDuenoDeRecinto;

    public function view(User $user, Evento $evento): bool
    {
        return $this->gestionaRecinto($user, $evento->teatro_id);
    }

    public function update(User $user, Evento $evento): bool
    {
        return $this->view($user, $evento);
    }

    public function delete(User $user, Evento $evento): bool
    {
        return $this->view($user, $evento);
    }
}
