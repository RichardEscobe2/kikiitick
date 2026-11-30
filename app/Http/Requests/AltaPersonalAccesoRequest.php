<?php

namespace App\Http\Requests;

use App\Rules\CorreoConDominio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AltaPersonalAccesoRequest extends FormRequest
{
    public const REGEX_NOMBRE = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/u';

    public function authorize(): bool
    {
        return true; // el middleware `rol:organizador,admin` de la ruta ya autoriza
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
            'nombre' => ['required', 'string', 'max:255', 'regex:'.self::REGEX_NOMBRE],
            'correo' => ['bail', 'required', 'string', 'max:255', new CorreoConDominio, 'unique:usuarios,correo'],
            // Un admin da de alta a nombre de un organizador; el organizador lo hace a su propio nombre.
            'organizador_id' => ['bail', Rule::requiredIf(fn () => $this->user()?->esAdmin()), 'nullable', 'integer', Rule::exists('usuarios', 'id')->where('rol', 'organizador')],
        ];
    }

    public function messages(): array
    {
        return ['nombre.regex' => 'El nombre solo puede contener letras y espacios.'];
    }
}
