<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DetalleVenta extends Model
{
    use HasFactory;

    protected $table = 'detalles_venta';

    protected $fillable = [
        'venta_id',
        'evento_id',
        'asiento_evento_id',
        'zona_evento_id',
        'zona_nombre',
        'precio_unitario',
        'comision_unitaria',
        'cantidad',
        'subtotal',
    ];

    public function evento()
    {
        return $this->belongsTo(Evento::class, 'evento_id')->withTrashed();
    }

    public function asientoEvento()
    {
        return $this->belongsTo(AsientoEvento::class, 'asiento_evento_id');
    }

    public function zonaEvento()
    {
        return $this->belongsTo(ZonaEvento::class, 'zona_evento_id');
    }

    public function venta()
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }
}
