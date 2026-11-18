<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Zona comercial de UN evento (nombre, color, nivel y precio). El recinto físico no
 * conoce zonas: se asignan sobre las butacas del layout que el evento hereda.
 */
class ZonaEvento extends Model
{
    protected $table = 'zonas_evento';

    protected $fillable = [
        'evento_id', 'nombre', 'nivel_proximidad', 'color', 'precio_base', 'comision_unitaria', 'orden',
    ];

    protected $casts = ['precio_base' => 'decimal:2', 'comision_unitaria' => 'decimal:2'];

    public function evento()
    {
        return $this->belongsTo(Evento::class, 'evento_id');
    }

    public function asientosEvento()
    {
        return $this->hasMany(AsientoEvento::class, 'zona_evento_id');
    }
}
