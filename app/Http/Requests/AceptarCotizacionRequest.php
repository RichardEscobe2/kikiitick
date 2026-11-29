<?php

namespace App\Http\Requests;

use App\Rules\ArchivoDocumentoReal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * RN-28 · Aceptación formal de la cotización: términos, firma digital (PNG real) e identificación oficial. La
 * propiedad y el estado de la solicitud los verifican el controlador (Policy) y el servicio.
 */
class AceptarCotizacionRequest extends FormRequest
{
    private const FIRMA_MAX_ANCHO = 2000;

    private const FIRMA_MAX_ALTO = 1000;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'acepta_terminos' => ['accepted'],
            'firma' => ['required', 'file', 'mimetypes:image/png', 'max:300'],
            'identificacion' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.ArchivoDocumentoReal::MAX_KB, new ArchivoDocumentoReal],
        ];
    }

    public function messages(): array
    {
        return [
            'acepta_terminos.accepted' => 'Debes aceptar los Términos y Condiciones y el Contrato de Servicio.',
            'firma.required' => 'Dibuja tu firma para continuar.',
            'firma.mimetypes' => 'La firma debe ser una imagen PNG.',
            'firma.max' => 'La firma es demasiado pesada.',
            'identificacion.mimes' => 'La identificación debe ser PDF, JPG o PNG.',
            'identificacion.max' => 'La identificación no puede pesar más de 10 MB.',
            'identificacion.uploaded' => ArchivoDocumentoReal::AVISO_NO_RECIBIDO,
        ];
    }

    /** La firma se valida como PNG de verdad (cabecera y dimensiones), no por su extensión. */
    public function after(): array
    {
        return [function ($validator) {
            $firma = $this->file('firma');
            if (! $firma instanceof UploadedFile || $validator->errors()->has('firma')) {
                return;
            }
            $info = @getimagesize($firma->getRealPath());
            if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > self::FIRMA_MAX_ANCHO || $info[1] > self::FIRMA_MAX_ALTO || $info[0] < 20 || $info[1] < 10) {
                $validator->errors()->add('firma', 'La firma no es una imagen PNG válida.');
            }
        }];
    }
}
