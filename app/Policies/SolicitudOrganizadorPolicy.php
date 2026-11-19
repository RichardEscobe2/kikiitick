<?php

namespace App\Policies;

use App\Models\SolicitudOrganizador;
use App\Models\User;

/** El solicitante ve y responde su solicitud; el admin la ve (decide por las rutas de administración). */
class SolicitudOrganizadorPolicy
{
    public function view(User $user, SolicitudOrganizador $solicitud): bool
    {
        return $user->esAdmin() || $this->esSuya($user, $solicitud);
    }

    /** Aceptar o declinar la cotización. */
    public function responder(User $user, SolicitudOrganizador $solicitud): bool
    {
        return $this->esSuya($user, $solicitud) && $solicitud->estaAbierta();
    }

    public function reportarPago(User $user, SolicitudOrganizador $solicitud): bool
    {
        return $this->responder($user, $solicitud);
    }

    public function subirDocumento(User $user, SolicitudOrganizador $solicitud): bool
    {
        return $this->responder($user, $solicitud);
    }

    private function esSuya(User $user, SolicitudOrganizador $solicitud): bool
    {
        return $user->id === $solicitud->usuario_id;
    }
}
