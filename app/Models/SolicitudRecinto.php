<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Recinto pedido dentro de una solicitud, con su plano matricial (celdas asiento|pasillo|escenario|vacio). */
class SolicitudRecinto extends Model
{
    protected $table = 'solicitud_recintos';

    protected $fillable = [
        'solicitud_id',
        'nombre',
        'ubicacion',
        'ciudad',
        'capacidad_declarada',
        'filas',
        'columnas',
        'tipo_escenario',
        'layout_json',
        'renta_anual_cotizada',
        'estatus_revision',
        'motivo_rechazo',
        'teatro_generado_id',
    ];

    protected $casts = [
        'capacidad_declarada' => 'integer',
        'filas' => 'integer',
        'columnas' => 'integer',
        'layout_json' => 'array',
        'renta_anual_cotizada' => 'decimal:2',
    ];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudOrganizador::class, 'solicitud_id');
    }

    public function teatroGenerado(): BelongsTo
    {
        return $this->belongsTo(Teatro::class, 'teatro_generado_id');
    }
}
