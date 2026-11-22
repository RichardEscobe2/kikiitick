<?php

namespace App\Http\Requests;

use App\Rules\CorreoConDominio;
use App\Rules\ReglasContrasena;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de cuenta de cliente (RN-24). El rol nunca viene del cliente: el controlador fuerza `cliente` (RN-02).
 */
class RegistroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** El correo se normaliza ANTES de validar `unique` (hoy «A@X.com» y «a@x.com» se trataban distinto). */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('correo'))) {
            $this->merge(['correo' => strtolower(trim($this->input('correo')))]);
        }
    }

    /** @return array<string,mixed> */
    public static function reglasCuenta(bool $confirmar = true): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'string', 'max:255', new CorreoConDominio, 'unique:usuarios,correo'],
            'contrasena' => ['required', 'string', ...ReglasContrasena::reglas(), ...($confirmar ? ['confirmed'] : [])],
        ];
    }

    public function rules(): array
    {
        // El registro público exige aceptar los Términos y Condiciones de Uso (`/terminos`).
        return self::reglasCuenta() + ['acepta_terminos' => ['accepted']];
    }

    public function messages(): array
    {
        return self::mensajesCuenta() + ['acepta_terminos.accepted' => 'Debes aceptar los Términos y condiciones para crear tu cuenta.'];
    }

    /** @return array<string,string> */
    public static function mensajesCuenta(): array
    {
        return ReglasContrasena::mensajes() + [
            'correo.unique' => 'Este correo electrónico ya está registrado.',
            'contrasena.confirmed' => 'La confirmación no coincide con la contraseña.',
        ];
    }
}
