<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Celda física de un layout (asiento, pasillo, escenario o espacio vacío). No tiene zona ni precio:
 * eso es configuración comercial del evento (asientos_evento.zona_evento_id).
 */
class Asiento extends Model
{
    use HasFactory;

    protected $table = 'asientos';

    protected $fillable = [
        'layout_id',
        'fila',
        'numero',
        'codigo',
        'slot_index',
        'fila_idx',
        'col_idx',
        'tipo',
    ];

    public function layout()
    {
        return $this->belongsTo(LayoutRecinto::class, 'layout_id');
    }

    public function estadosEvento()
    {
        return $this->hasMany(AsientoEvento::class, 'asiento_id');
    }
}
