<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePersonalAccesoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->nombre)) {
            $this->merge(['nombre' => trim(strip_tags($this->nombre))]);
        }
    }

    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'required', 'string', 'max:255', 'regex:'.AltaPersonalAccesoRequest::REGEX_NOMBRE],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
