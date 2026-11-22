<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * OWASP API4 (consumo de recursos sin límite) · rechaza con 413 las peticiones demasiado grandes ANTES de procesarlas:
 * 1 MB en JSON/API normal y 12 MB en multipart (documentos y portadas, que además validan su propio tope por archivo).
 * Se mide el `Content-Length` declarado y, si falta (chunked), el cuerpo realmente recibido.
 */
class EnforcePayloadLimits
{
    public function handle(Request $request, Closure $next): Response
    {
        $limite = $this->esMultipart($request) ? (int) config('kikitick.payload_max_multipart_bytes') : (int) config('kikitick.payload_max_json_bytes');
        $declarado = (int) $request->headers->get('Content-Length', 0);
        $real = $declarado > 0 || $request->isMethodSafe() ? 0 : strlen((string) $request->getContent());

        if ($declarado > $limite || $real > $limite) {
            return response()->json(['message' => 'La petición es demasiado grande.', 'limite_bytes' => $limite], 413);
        }

        return $next($request);
    }

    private function esMultipart(Request $request): bool
    {
        return str_starts_with(strtolower((string) $request->headers->get('Content-Type')), 'multipart/form-data');
    }
}
