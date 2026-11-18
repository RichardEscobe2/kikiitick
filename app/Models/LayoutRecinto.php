<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Versión del plano físico de un recinto. Un layout 'publicado' referenciado por
 * eventos es inmutable: para cambiarlo se clona a una versión nueva en borrador.
 */
class LayoutRecinto extends Model
{
    protected $table = 'layouts_recinto';

    protected $fillable = [
        'teatro_id', 'version', 'filas', 'columnas', 'tipo_escenario', 'estado', 'publicado_at',
    ];

    protected $casts = ['publicado_at' => 'datetime'];

    public function teatro()
    {
        return $this->belongsTo(Teatro::class, 'teatro_id');
    }

    public function asientos()
    {
        return $this->hasMany(Asiento::class, 'layout_id')->orderBy('fila_idx')->orderBy('col_idx');
    }
}
