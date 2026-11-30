<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AsientoEvento extends Model
{
    use HasFactory;

    protected $table = 'asientos_evento';

    protected $fillable = [
        'evento_id',
        'asiento_id',
        'zona_evento_id',
        'venta_id',
        'estado',
        'lock_version',
        'reservas_expiradas',
        'reservado_por_usuario_id',
        'reservado_hasta',
        'hold_usuario_id',
        'hold_hasta',
        'hold_consecutivos',
    ];

    protected $casts = [
        'reservado_hasta' => 'datetime',
        'hold_hasta' => 'datetime',
    ];

    public function evento()
    {
        return $this->belongsTo(Evento::class, 'evento_id');
    }

    public function zonaEvento()
    {
        return $this->belongsTo(ZonaEvento::class, 'zona_evento_id');
    }

    public function asiento()
    {
        return $this->belongsTo(Asiento::class, 'asiento_id');
    }
}
