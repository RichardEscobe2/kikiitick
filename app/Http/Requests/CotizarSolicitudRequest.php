<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CotizarSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // el middleware `admin` de la ruta ya autoriza
    }

    public function rules(): array
    {
        return [
            'monto_anual_cotizado'         => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'comision_por_boleto_cotizada' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'notas_cotizacion'             => ['nullable', 'string', 'max:2000'],
            'datos_bancarios_pago'         => ['nullable', 'string', 'max:2000'],
            'contrato_url'                 => ['nullable', 'url', 'max:500'],
        ];
    }
}
