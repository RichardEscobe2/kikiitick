<?php

namespace App\Http\Requests;

use App\Enums\Rol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltrosUsuariosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la ruta ya está protegida por `rol:admin`
    }

    public function rules(): array
    {
        return [
            'rol' => ['nullable', Rule::in(Rol::values())],
            'estatus_organizador' => ['nullable', Rule::in(['ninguno', 'pendiente', 'aprobado', 'rechazado'])],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
