<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * RNF-09 · Una sesión deja de valer en cuanto cambia la contraseña de su usuario (cambio propio con
 * `logoutOtherDevices`, restablecimiento por OTP o cambio por un administrador).
 *
 * Es el equivalente de `Illuminate\Session\Middleware\AuthenticateSession`, pero ligado SIEMPRE al guard `web`
 * (el de la sesión): el original usa el guard por defecto, que `auth:sanctum` cambia a `sanctum` y rompe (`viaRemember`).
 * Guarda en la sesión el hash vigente la primera vez que la ve y lo compara en cada petición; al terminar una petición
 * la sesión adopta el hash actual de su usuario, así que la que cambió la contraseña sigue válida.
 */
class InvalidarSesionSiCambiaContrasena
{
    private const CLAVE = 'password_hash_web';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $usuario = $guard->user();
        if (! $usuario || ! $usuario->getAuthPassword()) {
            return $next($request);
        }

        $sesion = $request->session();
        if (! $sesion->has(self::CLAVE)) {
            $sesion->put(self::CLAVE, $usuario->getAuthPassword());
        } elseif (! hash_equals((string) $sesion->get(self::CLAVE), (string) $usuario->getAuthPassword())) {
            $guard->logoutCurrentDevice();
            $sesion->flush();

            // Igual que el original de Laravel: la petición en curso tampoco debe pasar como autenticada.
            throw new AuthenticationException('Unauthenticated.', ['web']);
        }

        $respuesta = $next($request);

        // Si ESTA petición cambió la contraseña de su propio usuario (`logoutOtherDevices` la vuelve a cifrar), la sesión
        // actual adopta el hash nuevo y sigue válida; las demás quedan con el anterior y se cierran en su próxima petición.
        $vigente = $guard->user();
        if ($vigente && $vigente->getAuthPassword()) {
            $sesion->put(self::CLAVE, $vigente->getAuthPassword());
        }

        return $respuesta;
    }
}
