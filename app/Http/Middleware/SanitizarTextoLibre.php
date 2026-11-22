<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * OWASP A03 (XSS almacenado): los campos de TEXTO LIBRE (descripciones, motivos, observaciones, mensajes) llegan sin
 * etiquetas HTML ni caracteres de control. Vue ya escapa al pintar, pero el texto también viaja por correo, CSV y PDF, así
 * que se limpia en la entrada. Solo se tocan estas claves (contraseñas, correos y JSON de planos quedan intactos).
 */
class SanitizarTextoLibre
{
    /** Claves de texto libre que nunca deben contener marcado. */
    public const CLAVES = ['descripcion', 'subtitulo', 'titulo', 'motivo', 'observaciones', 'notas', 'notas_cotizacion', 'cuerpo', 'ubicacion', 'ciudad', 'referencia'];

    public function handle(Request $request, Closure $next): Response
    {
        $datos = $request->all();
        $limpios = $this->limpiar($datos);
        if ($limpios !== $datos) {
            $request->merge($limpios);
        }

        return $next($request);
    }

    /** @param  array<string,mixed>  $datos */
    private function limpiar(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $datos[$clave] = $this->limpiar($valor);
            } elseif (is_string($valor) && is_string($clave) && in_array($clave, self::CLAVES, true)) {
                $datos[$clave] = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($valor)) ?? '');
            }
        }

        return $datos;
    }
}
