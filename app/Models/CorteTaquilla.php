<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Corte de caja cerrado (RN-29). Append-only: una vez creado no se edita ni se borra; el modelo lo impide además de la API
 * (que no expone PUT/DELETE).
 */
class CorteTaquilla extends Model
{
    protected $table = 'cortes_taquilla';

    protected $fillable = [
        'organizador_id', 'taquilla_id', 'vendedor_id', 'fecha', 'ventas', 'boletos', 'total_sistema', 'efectivo_sistema',
        'tarjeta_sistema', 'efectivo_contado', 'diferencia', 'observaciones', 'cerrado_por', 'cerrado_at',
    ];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'total_sistema' => 'decimal:2', 'efectivo_sistema' => 'decimal:2', 'tarjeta_sistema' => 'decimal:2',
        'efectivo_contado' => 'decimal:2', 'diferencia' => 'decimal:2', 'cerrado_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un corte de caja cerrado es inmutable.'));
        static::deleting(fn () => throw new LogicException('Un corte de caja cerrado no se puede eliminar.'));
    }

    public function taquilla(): BelongsTo
    {
        return $this->belongsTo(Taquilla::class, 'taquilla_id')->withTrashed();
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendedor_id')->withTrashed();
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por')->withTrashed();
    }
}
