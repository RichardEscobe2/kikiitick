<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Transporte (OSI 4/6) · en producción toda petición debe llegar por HTTPS: una petición en claro se redirige (308, conserva
 * método y cuerpo). Detrás de un proxy, `isSecure()` usa `X-Forwarded-Proto` solo de los proxies de confianza
 * (`TRUSTED_PROXIES`). El chequeo de salud `/up` queda exento para que el balanceador pueda consultarlo por HTTP.
 */
class ForzarHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production') && ! $request->isSecure() && ! $request->is('up')) {
            return redirect()->secure($request->getRequestUri(), 308);
        }

        return $next($request);
    }
}
