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
        'estatus',
    ];

    protected $casts = [
        'fecha_hora' => 'datetime',
        'comision_por_boleto' => 'decimal:2',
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
