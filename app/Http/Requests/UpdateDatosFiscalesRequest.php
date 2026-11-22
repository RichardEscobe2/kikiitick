<?php

namespace App\Http\Requests;

use App\Rules\CorreoConDominio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDatosFiscalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // solo opera sobre los datos del propio usuario autenticado
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'rfc' => is_string($this->rfc) ? strtoupper(trim($this->rfc)) : $this->rfc,
            'razon_social' => is_string($this->razon_social) ? trim(strip_tags($this->razon_social)) : $this->razon_social,
        ]);
    }

    public function rules(): array
    {
        return [
            // Persona moral (12) o física (13): 3-4 letras, 6 dígitos de fecha y homoclave de 3.
            'rfc' => ['required', 'string', 'max:13', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/'],
            'razon_social' => ['required', 'string', 'max:255'],
            'regimen_fiscal' => ['required', Rule::in(array_keys(config('catalogos.regimenes_fiscales')))],
            'codigo_postal' => ['required', 'digits:5'],
            'uso_cfdi' => ['required', Rule::in(array_keys(config('catalogos.usos_cfdi')))],
            // Mismo criterio que las altas de cuenta (RN-24): `a@gmail` no es un correo de facturación.
            'correo_facturacion' => ['nullable', 'string', 'max:255', new CorreoConDominio],
        ];
    }

    public function messages(): array
    {
        return [
            'rfc.regex' => 'El RFC debe tener 12 o 13 caracteres con el formato oficial.',
            'regimen_fiscal.in' => 'Elige un régimen fiscal de la lista.',
            'uso_cfdi.in' => 'Elige un uso de CFDI de la lista.',
        ];
    }
}
