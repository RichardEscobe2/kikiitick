<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudDocumento extends Model
{
    protected $table = 'solicitud_documentos';

    protected $fillable = ['solicitud_id', 'tipo', 'disco', 'ruta', 'nombre_original', 'mime', 'tamano_bytes', 'subido_por', 'verificado_at'];

    protected $casts = ['verificado_at' => 'datetime', 'tamano_bytes' => 'integer'];

    protected $touches = [];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudOrganizador::class, 'solicitud_id');
    }
}
