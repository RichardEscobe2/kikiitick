<?php

namespace App\Models;

use App\Enums\EstatusDocumento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudDocumento extends Model
{
    protected $table = 'solicitud_documentos';

    protected $fillable = ['solicitud_id', 'tipo', 'disco', 'ruta', 'nombre_original', 'mime', 'tamano_bytes', 'subido_por', 'verificado_at', 'estatus', 'motivo_rechazo', 'revisado_por', 'revisado_at'];

    /** La ruta física y el disco nunca salen en un JSON: los archivos se piden con enlace firmado. */
    protected $hidden = ['ruta', 'disco'];

    protected $casts = ['verificado_at' => 'datetime', 'revisado_at' => 'datetime', 'tamano_bytes' => 'integer'];

    public function estaVerificado(): bool
    {
        return $this->estatus === EstatusDocumento::Verificado->value;
    }

    public function estaRechazado(): bool
    {
        return $this->estatus === EstatusDocumento::Rechazado->value;
    }

    protected $touches = [];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudOrganizador::class, 'solicitud_id');
    }
}
