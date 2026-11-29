<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CambioExpediente extends Model
{
    protected $table = 'cambios_expediente';

    protected $fillable = ['solicitud_id', 'usuario_id', 'tipo', 'documento_tipo', 'datos', 'estatus', 'motivo_rechazo', 'revisado_por', 'revisado_at'];

    protected $casts = ['datos' => 'encrypted:array', 'revisado_at' => 'datetime'];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudOrganizador::class, 'solicitud_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
