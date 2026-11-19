<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Evento extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'eventos';

    protected $fillable = [
        'teatro_id',
        'layout_id',
        'titulo',
        'descripcion',
        'imagen_url',
        'categoria',
        'fecha_hora',
        'apertura_puertas_minutos',
        'max_boletos_por_orden',
        'comision_fija_empresa',
        'estatus',
    ];

    protected $casts = [
        'fecha_hora' => 'datetime',
        'comision_fija_empresa' => 'decimal:2',
    ];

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
