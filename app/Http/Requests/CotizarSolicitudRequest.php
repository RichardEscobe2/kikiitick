<?php

namespace App\Http\Requests;

use App\Rules\ClabeInterbancaria;
use Illuminate\Foundation\Http\FormRequest;

/** Cotización por recinto (R-03): la renta se captura por recinto y el total se deriva en el servicio. */
class CotizarSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // el middleware `rol:admin` de la ruta ya autoriza
    }

    public function rules(): array
    {
        return [
            'rentas_por_recinto' => ['required', 'array', 'min:1', 'max:50'],
            'rentas_por_recinto.*' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            // RN-21: porcentaje del precio del boleto; el tope sale de la configuración (una sola definición).
            'comision_porcentaje' => ['required', 'numeric', 'min:0', 'max:'.config('kikitick.comision_maxima')],
            // RN-22: duración del CONTRATO en meses (distinta de la vigencia de la cotización, en días).
            'meses_contrato' => ['required', 'integer', 'min:1', 'max:'.config('kikitick.contrato_meses_maximo')],
            'vigencia_dias' => ['nullable', 'integer', 'min:1', 'max:90'],
            'notas_cotizacion' => ['nullable', 'string', 'max:2000'],
            'datos_bancarios' => ['required', 'array', 'max:5'],
            'datos_bancarios.banco' => ['required', 'string', 'max:80'],
            'datos_bancarios.beneficiario' => ['required', 'string', 'max:150'],
            'datos_bancarios.clabe' => ['required', 'string', 'max:30', new ClabeInterbancaria],
        ];
    }

    public function messages(): array
    {
        $maxComision = config('kikitick.comision_maxima');
        $maxMeses = config('kikitick.contrato_meses_maximo');

        return [
            'comision_porcentaje.max' => "La comisión no puede ser mayor a {$maxComision} %.",
            'comision_porcentaje.min' => 'La comisión no puede ser negativa.',
            'meses_contrato.max' => "La vigencia máxima del contrato es de {$maxMeses} meses.",
            'meses_contrato.min' => 'El contrato debe durar al menos 1 mes.',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach (array_keys((array) $this->input('rentas_por_recinto', [])) as $id) {
                if (! ctype_digit((string) $id)) {
                    $validator->errors()->add('rentas_por_recinto', 'Cada renta debe indicarse con el id del recinto.');
                    break;
                }
            }
        }];
    }
}
