<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prefactura extends Model
{
    protected $table = 'prefacturas';

    protected $fillable = ['venta_id', 'rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal', 'uso_cfdi', 'correo_facturacion', 'folio', 'monto', 'sellado_en', 'hash'];

    protected $casts = ['rfc' => 'encrypted', 'razon_social' => 'encrypted', 'correo_facturacion' => 'encrypted'];

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }
}
