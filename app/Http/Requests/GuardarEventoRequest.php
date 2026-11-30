<?php

namespace App\Http\Requests;

use App\Enums\CategoriaEvento;
use App\Models\Evento;
use App\Services\CompraService;
use App\Services\ImagenEventoService;
use App\Support\Negocio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Validación de crear (POST) y editar (PUT) un evento, incluida la imagen de portada (RF-28 / RNF-10). */
class GuardarEventoRequest extends FormRequest
{
    public const MAX_IMAGEN_KB = 5120;

    public function authorize(): bool
    {
        return true; // la propiedad del recinto/evento se resuelve en el controlador (Policy)
    }

    public function rules(): array
    {
        $crea = $this->isMethod('POST');

        return [
            'teatro_id' => 'bail|required|integer|exists:teatros,id',
            'titulo' => 'required|string|max:255',
            'subtitulo' => 'nullable|string|max:160',
            'descripcion' => 'nullable|string|max:2000',
            // MIME REAL del contenido (no la extensión): un .php renombrado a .jpg se rechaza; el SVG no está permitido.
            'imagen' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.self::MAX_IMAGEN_KB],
            'imagen_url' => ['bail', 'nullable', 'string', 'max:500', 'prohibits:imagen', function (string $atributo, mixed $valor, \Closure $fallar) {
                if ($valor === null || $valor === '' || ImagenEventoService::esRutaInterna((string) $valor)) {
                    return;
                }
                if (! preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', (string) $valor)) {
                    $fallar('El enlace de la imagen debe empezar con http:// o https://.');
                }
            }],
            'categoria' => ['required', Rule::enum(CategoriaEvento::class)],
            'fecha_hora' => $crea ? ['required', 'date', function (string $atributo, mixed $valor, \Closure $fallar) {
                // La hora tecleada es la local del recinto.
                if (is_string($valor) && strtotime($valor) !== false && Carbon::parse($valor, Negocio::zona())->lessThanOrEqualTo(now())) {
                    $fallar('La fecha y hora del evento debe ser posterior a la fecha actual.');
                }
            }] : 'required|date',
            'apertura_puertas_minutos' => 'nullable|integer|min:0|max:720',
            'duracion_minutos' => 'nullable|integer|min:1|max:1440',
            'clasificacion' => ['nullable', 'string', Rule::in(Evento::CLASIFICACIONES)],
            'max_boletos_por_orden' => 'nullable|integer|min:1|max:'.CompraService::MAX_BOLETOS_POR_ORDEN,
            'estatus' => $crea ? 'nullable|in:borrador,activo,finalizado' : 'required|in:borrador,activo,finalizado',
        ];
    }

    public function messages(): array
    {
        return [
            'teatro_id.exists' => 'El recinto seleccionado no existe.',
            'imagen.file' => 'No pudimos recibir el archivo de la imagen.',
            'imagen.mimetypes' => 'La imagen debe ser PNG, JPG o WebP.',
            'imagen.max' => 'La imagen no puede pesar más de 5 MB.',
            'imagen_url.prohibits' => 'Sube un archivo o usa un enlace, no ambos.',
        ];
    }
}
