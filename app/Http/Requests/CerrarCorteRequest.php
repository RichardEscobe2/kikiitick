<?php

namespace App\Http\Requests;

use App\Support\Negocio;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cierre de un corte de caja. El servidor recalcula lo esperado: aquí solo entra lo que captura el organizador
 * (el efectivo que contó) y qué caja y día se cierran. Cualquier importe «esperado» que envíe el cliente se ignora.
 */
class CerrarCorteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // el rol lo exige la ruta y la propiedad de la taquilla, el servicio
    }

    public function rules(): array
    {
        return [
            'fecha' => ['bail', 'required', 'string', 'max:10', 'date_format:Y-m-d', 'before_or_equal:'.Negocio::hoy()->toDateString()],
            'taquilla_id' => ['required', 'integer'],
            'vendedor_id' => ['required', 'integer'],
            'efectivo_contado' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha.before_or_equal' => 'No se puede cerrar el corte de un día futuro.',
            'efectivo_contado.required' => 'Captura el efectivo que contaste en la caja.',
            'efectivo_contado.min' => 'El efectivo contado no puede ser negativo.',
        ];
    }
}
