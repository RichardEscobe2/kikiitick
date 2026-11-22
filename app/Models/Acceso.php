<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Acceso extends Model
{
    protected $table = 'accesos';

    protected $fillable = [
        'venta_id',
        'detalle_venta_id',
        'asiento_evento_id',
        'tipo_boleto',
        'clave_evento',
        'numero_control',
        'hash_seguridad',
        'token_qr',
        'seccion_pasillo',
        'fila_palco',
        'numero_asiento',
        'estatus',
        'escaneado_at',
        'validado_por_usuario_id',
    ];

    /** La firma interna del boleto no sale en ningún JSON. */
    protected $hidden = ['hash_seguridad'];

    protected $casts = [
        'escaneado_at' => 'datetime',
    ];

    public function detalleVenta()
    {
        return $this->belongsTo(DetalleVenta::class, 'detalle_venta_id');
    }

    public function asientoEvento()
    {
        return $this->belongsTo(AsientoEvento::class, 'asiento_evento_id');
    }

    public function validadoPor()
    {
        return $this->belongsTo(User::class, 'validado_por_usuario_id');
    }

    public function venta()
    {
        return $this->belongsTo(Venta::class);
    }
}
