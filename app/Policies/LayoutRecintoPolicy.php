<?php

namespace App\Policies;

use App\Models\LayoutRecinto;
use App\Models\User;
use App\Policies\Concerns\ResuelveDuenoDeRecinto;

class LayoutRecintoPolicy
{
    use ResuelveDuenoDeRecinto;

    public function view(User $user, LayoutRecinto $layout): bool
    {
        return $this->gestionaRecinto($user, $layout->teatro_id);
    }

    public function update(User $user, LayoutRecinto $layout): bool
    {
        return $this->view($user, $layout);
    }

    public function publicar(User $user, LayoutRecinto $layout): bool
    {
        return $this->view($user, $layout);
    }

    public function clonar(User $user, LayoutRecinto $layout): bool
    {
        return $this->view($user, $layout);
    }
}
