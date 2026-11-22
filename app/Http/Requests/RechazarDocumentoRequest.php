<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A-01: el motivo es obligatorio porque el solicitante lo recibe tal cual para poder corregir su documento. */
class RechazarDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // el middleware `rol:admin` de la ruta ya autoriza
    }

    public function rules(): array
    {
        return ['motivo' => ['required', 'string', 'min:10', 'max:500']];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Escribe el motivo: el solicitante lo recibe para corregir su documento.',
            'motivo.min' => 'El motivo debe tener al menos 10 caracteres.',
        ];
    }
}
