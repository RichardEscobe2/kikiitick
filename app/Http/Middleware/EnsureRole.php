<?php

namespace App\Http\Middleware;

use App\Enums\Rol;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autorización por rol: `rol:admin,organizador`. Un `organizador` solo pasa si su solicitud está aprobada
 * (RN-15). Reemplaza a los antiguos EnsureUserIsAdmin / EnsureUserIsOrganizador (RN-02).
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $permitidos = array_filter(array_map(fn ($r) => Rol::tryFrom($r), $roles));

        $pasa = $user && collect($permitidos)->contains(fn (Rol $r) => match ($r) {
            Rol::Organizador => $user->esOrganizadorAprobado(),
            default => $user->rol === $r->value,
        });

        if (! $pasa) {
            return response()->json(['message' => $this->mensaje($permitidos)], 403);
        }

        return $next($request);
    }

    /** @param  array<int,Rol>  $roles */
    private function mensaje(array $roles): string
    {
        $valores = array_map(fn (Rol $r) => $r->value, $roles);

        return match (true) {
            $valores === ['admin'] => 'Acceso denegado. Se requiere rol de administrador.',
            in_array('vendedor', $valores, true) => 'Acceso denegado. Se requiere una cuenta de taquilla, organizador o administrador.',
            in_array('organizador', $valores, true) => 'Acceso denegado. Se requiere una cuenta de organizador aprobada.',
            default => 'Acceso denegado. No tienes permiso para esta acción.',
        };
    }
}
