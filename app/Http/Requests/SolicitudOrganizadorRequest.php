<?php

namespace App\Http\Requests;

use App\Rules\ArchivoDocumentoReal;
use App\Rules\CorreoConDominio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de la solicitud de contratación SaaS (alta de organizador o ampliación de recintos).
 * Las reglas viven en un método estático para reutilizarlas en el registro directo de organizador.
 */
class SolicitudOrganizadorRequest extends FormRequest
{
    private const REGEX_NOMBRE = '/^[a-zA-Z\s\x{00C1}\x{00C9}\x{00CD}\x{00D3}\x{00DA}\x{00E1}\x{00E9}\x{00ED}\x{00F3}\x{00FA}\x{00D1}\x{00F1}]+$/u';

    public function authorize(): bool
    {
        return true; // el rol se resuelve en SolicitudOrganizadorService::crear()
    }

    /** Los opcionales vacíos llegan como '' desde los formularios; se tratan como ausentes. */
    protected function prepareForValidation(): void
    {
        $this->merge(collect(['descripcion', 'rfc', 'razon_social', 'regimen_fiscal', 'domicilio_fiscal', 'codigo_postal_fiscal',
            'representante_legal', 'telefono_contacto', 'correo_facturacion'])
            ->mapWithKeys(fn ($k) => [$k => $this->filled($k) ? $this->input($k) : null])->all());
    }

    public function rules(): array
    {
        // Un cliente debe dar todos los datos fiscales; un organizador activo que amplía puede reutilizar los aprobados.
        return self::reglas($this->user()?->rol !== 'organizador');
    }

    /** @return array<string,mixed> */
    public static function reglas(bool $exigirFiscales): array
    {
        $fiscal = $exigirFiscales ? 'required' : 'nullable';

        return [
            'razon_social' => [$fiscal, 'string', 'max:255'],
            'rfc' => [$fiscal, 'string', 'max:13', 'regex:/^[A-Z0-9]{12,13}$/'],
            'regimen_fiscal' => [$fiscal, 'string', 'max:120'],
            'domicilio_fiscal' => [$fiscal, 'string', 'max:255'],
            'codigo_postal_fiscal' => [$fiscal, 'string', 'digits:5'],
            'representante_legal' => [$fiscal, 'string', 'max:255', 'regex:'.self::REGEX_NOMBRE],
            'telefono_contacto' => [$fiscal, 'string', 'digits:10'],
            'correo_facturacion' => [$fiscal, 'string', 'max:255', new CorreoConDominio],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'constancia_fiscal' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.ArchivoDocumentoReal::MAX_KB, new ArchivoDocumentoReal],
            'identificacion_oficial' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.ArchivoDocumentoReal::MAX_KB, new ArchivoDocumentoReal],

            'recintos' => ['required', 'array', 'min:1', 'max:10'],
            'recintos.*.nombre' => ['required', 'string', 'max:250', 'regex:'.self::REGEX_NOMBRE],
            'recintos.*.ubicacion' => ['required', 'string', 'max:255'],
            'recintos.*.ciudad' => ['nullable', 'string', 'max:80'],
            'recintos.*.capacidad_declarada' => ['required', 'integer', 'min:1', 'max:100000'],
            'recintos.*.tipo_escenario' => ['required', Rule::in(['frontal', 'centro'])],
            'recintos.*.filas' => ['required', 'integer', 'min:1', 'max:40'],
            'recintos.*.columnas' => ['required', 'integer', 'min:1', 'max:40'],
            'recintos.*.layout_json' => ['nullable', 'array', 'max:1600'],
            'recintos.*.layout_json.*.fila' => ['required', 'integer', 'min:0'],
            'recintos.*.layout_json.*.columna' => ['required', 'integer', 'min:0'],
            'recintos.*.layout_json.*.tipo' => ['required', Rule::in(['asiento', 'pasillo', 'escenario', 'vacio'])],
        ];
    }

    public function messages(): array
    {
        return [
            'telefono_contacto.digits' => 'El teléfono debe tener exactamente 10 dígitos.',
            'rfc.regex' => 'El RFC debe tener entre 12 y 13 caracteres (solo letras mayúsculas y números).',
            'codigo_postal_fiscal.digits' => 'El código postal fiscal debe tener 5 dígitos.',
            'recintos.*.nombre.regex' => 'El nombre del recinto solo puede contener letras y espacios (sin números ni símbolos).',
            'representante_legal.regex' => 'El nombre del representante legal solo puede contener letras y espacios.',
        ];
    }
}
