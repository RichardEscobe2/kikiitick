<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * RNF-09 · Una sesión deja de valer en cuanto cambia la contraseña de su usuario (cambio propio con
 * `logoutOtherDevices`, restablecimiento por OTP o cambio por un administrador).
 *
 * Es el equivalente de `Illuminate\Session\Middleware\AuthenticateSession`, pero ligado SIEMPRE al guard `web`
 * (el de la sesión): el original usa el guard por defecto, que `auth:sanctum` cambia a `sanctum` y rompe (`viaRemember`).
 * Guarda en la sesión la huella vigente (la misma que escribe el guard al iniciar sesión: HMAC del hash) y la compara en
 * cada petición; al terminar una petición la sesión adopta la de su usuario, así que la que cambió la contraseña sigue
 * válida. También acepta el hash sin HMAC que guardaban las sesiones abiertas antes de actualizar el framework.
 */
class InvalidarSesionSiCambiaContrasena
{
    private const CLAVE = 'password_hash_web';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $usuario = $guard->user();
        if (! $usuario || ! $usuario->getAuthPassword()) {
            return $next($request);
        }

        $sesion = $request->session();
        if (! $sesion->has(self::CLAVE)) {
            $sesion->put(self::CLAVE, $guard->hashPasswordForCookie($usuario->getAuthPassword()));
        } elseif (! $this->coincide($guard, (string) $sesion->get(self::CLAVE), (string) $usuario->getAuthPassword())) {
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
            $sesion->put(self::CLAVE, $guard->hashPasswordForCookie($vigente->getAuthPassword()));
        }

        return $respuesta;
    }

    private function coincide(SessionGuard $guard, string $guardada, string $hash): bool
    {
        return hash_equals($guard->hashPasswordForCookie($hash), $guardada) || hash_equals($hash, $guardada);
    }
}
