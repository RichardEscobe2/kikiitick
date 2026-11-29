<?php

namespace App\Http\Requests;

use App\Enums\TipoDocumento;
use App\Rules\ArchivoDocumentoReal;
use App\Services\SolicitudDocumentoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubirDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la propiedad de la solicitud la verifica el controlador con la Policy
    }

    public function rules(): array
    {
        // El administrador sube cualquier tipo (incluido el contrato); el solicitante, solo los suyos.
        $tipos = $this->user()?->esAdmin() && $this->routeIs('admin.*')
            ? TipoDocumento::values()
            : array_map(fn (TipoDocumento $t) => $t->value, SolicitudDocumentoService::TIPOS_SOLICITANTE);

        return [
            'tipo' => ['required', Rule::in($tipos)],
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.ArchivoDocumentoReal::MAX_KB, new ArchivoDocumentoReal],
        ];
    }

    public function messages(): array
    {
        return [
            'archivo.mimes' => 'El archivo debe ser PDF, JPG o PNG.',
            'archivo.max' => ArchivoDocumentoReal::AVISO_TAMANO,
            'archivo.uploaded' => ArchivoDocumentoReal::AVISO_NO_RECIBIDO,
            'tipo.in' => 'Ese tipo de documento no está permitido.',
        ];
    }
}
