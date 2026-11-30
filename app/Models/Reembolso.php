<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dinero que hay que devolver (o que ya se devolvió) de una orden. `payment_id` es único: un cobro se reembolsa una vez.
 *
 * @property string $estado pendiente | completado | manual
 */
class Reembolso extends Model
{
    public const PAGO_TARDIO = 'pago_tardio';

    public const BUTACAS_NO_DISPONIBLES = 'butacas_no_disponibles';

    public const EVENTO_CANCELADO = 'evento_cancelado';

    public const PAGO_DUPLICADO = 'pago_duplicado';

    protected $table = 'reembolsos';

    protected $fillable = [
        'venta_id', 'payment_id', 'monto', 'motivo', 'metodo', 'estado', 'referencia_externa', 'intentos', 'ultimo_error',
        'bloqueado_hasta', 'completado_at',
    ];

    protected $casts = ['monto' => 'decimal:2', 'bloqueado_hasta' => 'datetime', 'completado_at' => 'datetime'];

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }
}
