<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AprobarSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // el middleware `admin` de la ruta ya autoriza
    }

    public function rules(): array
    {
        return [
            'recintos_aprobados'   => ['required', 'array', 'min:1'],
            'recintos_aprobados.*' => ['integer'],
            'motivos'              => ['nullable', 'array'],
            'motivos.*'            => ['nullable', 'string', 'max:1000'],
        ];
    }
}
