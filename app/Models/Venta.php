<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Venta extends Model
{
    use HasFactory;

    protected $table = 'ventas';

    protected $fillable = [
        'usuario_id',
        'evento_id',
        'vendido_por_usuario_id',
        'taquilla_id',
        'monto_neto',
        'total_comisiones',
        'monto_total',
        'estatus_pago',
        'metodo_pago',
        'requiere_factura',
        'fecha_venta',
    ];

    protected $casts = ['requiere_factura' => 'boolean'];

    public function evento(): BelongsTo
    {
        // withTrashed: un evento archivado (soft delete) sigue siendo el evento de sus ventas históricas.
        return $this->belongsTo(Evento::class, 'evento_id')->withTrashed();
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Personal de taquilla que procesó la venta (null en compras en línea).
     */
    public function vendidoPor()
    {
        return $this->belongsTo(User::class, 'vendido_por_usuario_id');
    }

    public function detalles()
    {
        return $this->hasMany(DetalleVenta::class, 'venta_id');
    }

    public function accesos()
    {
        return $this->hasMany(Acceso::class, 'venta_id');
    }

    public function taquilla()
    {
        return $this->belongsTo(Taquilla::class, 'taquilla_id');
    }

    /** Cajero que procesó la venta de taquilla (nulo en ventas en línea). */
    public function vendedor()
    {
        return $this->belongsTo(User::class, 'vendido_por_usuario_id');
    }
}
