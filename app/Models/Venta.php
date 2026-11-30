<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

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
        'pago_id',
        'pago_revisado_at',
        'correo_comprador',
    ];

    protected $casts = ['requiere_factura' => 'boolean', 'fecha_venta' => 'datetime', 'pago_revisado_at' => 'datetime', 'correo_comprador' => 'encrypted'];

    /** El correo del comprador de mostrador no sale en ningún JSON. */
    protected $hidden = ['correo_comprador'];

    public function reembolsos(): HasMany
    {
        return $this->hasMany(Reembolso::class, 'venta_id');
    }

    /** Folio visible de la orden («KT-000123»): se deriva del id, no se almacena. */
    protected function folio(): Attribute
    {
        return Attribute::get(fn () => 'KT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT));
    }

    /** Hasta cuándo siguen apartadas las butacas de una orden pendiente (límite de pago); null si ya no hay apartado vigente. */
    public function pagoExpiraAt(): ?Carbon
    {
        $hasta = AsientoEvento::where('venta_id', $this->id)->where('estado', 'reservado')->max('reservado_hasta');

        return $hasta ? Carbon::parse($hasta) : null;
    }

    /** Líneas del resumen: butacas agrupadas por zona y precio (con los valores CONGELADOS en la venta). */
    public function lineasResumen(): array
    {
        return $this->detalles()->get()
            ->groupBy(fn (DetalleVenta $d) => $d->zona_nombre.'|'.$d->precio_unitario.'|'.$d->comision_unitaria)
            ->map(fn ($g) => [
                'zona_nombre' => $g->first()->zona_nombre,
                'cantidad' => (int) $g->sum('cantidad'),
                'precio_unitario' => (float) $g->first()->precio_unitario,
                'comision_unitaria' => (float) $g->first()->comision_unitaria,
            ])->values()->all();
    }

    public function evento(): BelongsTo
    {
        // withTrashed: un evento archivado (soft delete) sigue siendo el evento de sus ventas históricas.
        return $this->belongsTo(Evento::class, 'evento_id')->withTrashed();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Personal de taquilla que procesó la venta (null en compras en línea).
     */
    public function vendidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendido_por_usuario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleVenta::class, 'venta_id');
    }

    public function accesos(): HasMany
    {
        return $this->hasMany(Acceso::class, 'venta_id');
    }

    public function taquilla(): BelongsTo
    {
        return $this->belongsTo(Taquilla::class, 'taquilla_id');
    }

    /** Cajero que procesó la venta de taquilla (nulo en ventas en línea). */
    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendido_por_usuario_id');
    }
}
