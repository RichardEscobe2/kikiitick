<?php

namespace App\Http\Requests;

use App\Services\AuditoriaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltrosAuditoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la ruta ya está protegida por el middleware de rol admin
    }

    public function rules(): array
    {
        return [
            'categoria' => ['nullable', 'string', Rule::in(AuditoriaService::claves())],
            'nivel' => ['nullable', Rule::in(['INFO', 'WARN', 'CRIT'])],
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
