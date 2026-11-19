<?php

namespace App\Http\Requests;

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
            'rentas_por_recinto'           => ['required', 'array', 'min:1'],
            'rentas_por_recinto.*'         => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'comision_por_boleto_cotizada' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'vigencia_dias'                => ['nullable', 'integer', 'min:1', 'max:90'],
            'notas_cotizacion'             => ['nullable', 'string', 'max:2000'],
            'datos_bancarios_pago'         => ['nullable', 'string', 'max:2000'],
            'contrato_url'                 => ['nullable', 'url', 'max:500'],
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
