<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En producción solo se atienden los nombres propios (el de APP_URL, los de KIKITICK_HOSTS y la consulta de salud local):
 * un `Host` ajeno no debe decidir con qué dominio se generan enlaces, redirecciones ni recursos.
 */
class HostPermitido
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production') && ! in_array(strtolower($request->getHost()), $this->permitidos(), true)) {
            abort(400, 'Nombre de host no permitido.');
        }

        return $next($request);
    }

    /** @return list<string> */
    private function permitidos(): array
    {
        $propio = parse_url((string) config('app.url'), PHP_URL_HOST);
        $extra = array_map('trim', explode(',', (string) config('kikitick.hosts_adicionales')));

        return array_values(array_filter(array_map('strtolower', [(string) $propio, ...$extra, 'localhost', '127.0.0.1'])));
    }
}
