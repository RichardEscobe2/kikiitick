<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $comision_por_boleto monto fijo heredado (decimal)
 * @property string|null $comision_porcentaje RN-21: % del precio por boleto, congelado al crear el evento
 */
class Evento extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'eventos';

    /** Catálogo de clasificación por edad (también se sirve en /api/catalogos). */
    public const CLASIFICACIONES = ['Público general', '+8', '+12', '+15', '+18'];

    protected $fillable = [
        'teatro_id',
        'layout_id',
        'titulo',
        'subtitulo',
        'descripcion',
        'imagen_url',
        'categoria',
        'fecha_hora',
        'apertura_puertas_minutos',
        'duracion_minutos',
        'clasificacion',
        'max_boletos_por_orden',
        'comision_por_boleto',
        'comision_porcentaje',
        'estatus',
    ];

    protected $casts = [
        'fecha_hora' => 'datetime',
        'comision_por_boleto' => 'decimal:2',
        'comision_porcentaje' => 'decimal:2',
    ];

    /**
     * RN-21 · Comisión de la plataforma por UN boleto. Con porcentaje (el modelo vigente) es `precio × % ÷ 100`, redondeada
     * a centavos y congelada en cada línea de venta. Los eventos sin porcentaje (datos heredados) conservan el modelo
     * anterior: monto fijo del evento + el de su zona.
     */
    public function comisionPorBoleto(float $precio, float $comisionZona = 0.0): float
    {
        if ($this->comision_porcentaje !== null) {
            return round($precio * (float) $this->comision_porcentaje / 100, 2);
        }

        return round((float) $this->comision_por_boleto + $comisionZona, 2);
    }

    /**
     * Relación: Un evento pertenece a un Teatro/Recinto
     */
    public function teatro(): BelongsTo
    {
        return $this->belongsTo(Teatro::class, 'teatro_id');
    }

    public function layout()
    {
        return $this->belongsTo(LayoutRecinto::class, 'layout_id');
    }

    public function zonasEvento()
    {
        return $this->hasMany(ZonaEvento::class, 'evento_id')->orderBy('orden');
    }

    public function asientosEvento()
    {
        return $this->hasMany(AsientoEvento::class, 'evento_id');
    }
}
