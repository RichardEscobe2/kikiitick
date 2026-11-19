<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Recinto físico. Solo conoce su aforo máximo y sus planos versionados (layouts_recinto); la
 * geometría vive en el layout y las zonas/tarifas en cada evento. Se archiva (soft delete) en
 * lugar de borrarse, para conservar el plano que fijaron sus eventos y su histórico.
 */
class Teatro extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'teatros';

    public $timestamps = false;

    protected $fillable = [
        'usuario_id',
        'nombre',
        'ubicacion',
        'ciudad',
        'telefono',
        'capacidad_total',
        'layout_activo_id',
        'suscripcion_id',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function layouts()
    {
        return $this->hasMany(LayoutRecinto::class, 'teatro_id');
    }

    public function layoutActivo()
    {
        return $this->belongsTo(LayoutRecinto::class, 'layout_activo_id');
    }

    public function solicitudRecinto()
    {
        return $this->hasOne(SolicitudRecinto::class, 'teatro_generado_id');
    }

    public function eventos()
    {
        return $this->hasMany(Evento::class, 'teatro_id');
    }
}
