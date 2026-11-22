<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * OWASP A03 (XSS almacenado, inyección de caracteres de control). Se aplica a toda entrada:
 *  - TODAS las cadenas pierden los caracteres de control (`\0`, ESC…) y las secuencias UTF-8 inválidas; se conservan salto de
 *    línea y tabulador y todos los caracteres válidos del español (á é í ó ú ñ ü ¿ ¡).
 *  - Los campos de TEXTO LIBRE (descripciones, motivos, observaciones, mensajes…) pierden además TODO marcado HTML
 *    (`<script>`, `<img onerror=…>`, `<iframe>`…): el texto también viaja por correo, CSV y PDF.
 * Las contraseñas y claves de acceso nunca se modifican (se guardan tal cual las escribió la persona).
 */
class SanitizeStrings
{
    /** Claves de texto libre que nunca deben contener marcado. */
    public const CLAVES_TEXTO = ['descripcion', 'subtitulo', 'titulo', 'motivo', 'observaciones', 'notas', 'notas_cotizacion', 'cuerpo', 'ubicacion', 'ciudad', 'referencia', 'nombre', 'razon_social', 'representante_legal', 'domicilio_fiscal', 'beneficiario', 'banco'];

    /** Claves que jamás se tocan. */
    public const CLAVES_INTACTAS = ['contrasena', 'contrasena_actual', 'contrasena_confirmation', 'password', 'password_confirmation', 'token', 'codigo'];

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
            } elseif (is_string($valor) && ! (is_string($clave) && in_array($clave, self::CLAVES_INTACTAS, true))) {
                $texto = self::sinControl($valor);
                if (is_string($clave) && in_array($clave, self::CLAVES_TEXTO, true)) {
                    $texto = trim(strip_tags($texto));
                }
                $datos[$clave] = $texto;
            }
        }

        return $datos;
    }

    /** Quita caracteres de control (menos \n, \r y \t) y UTF-8 inválido. */
    public static function sinControl(string $valor): string
    {
        $valor = mb_convert_encoding($valor, 'UTF-8', 'UTF-8');   // descarta secuencias inválidas

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $valor) ?? '';
    }
}
