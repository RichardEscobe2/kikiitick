<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hilo formal de aclaraciones entre el solicitante y un administrador sobre una solicitud abierta. */
class SolicitudComentario extends Model
{
    public const AUTOR_SOLICITANTE = 'solicitante';

    public const AUTOR_ADMIN = 'admin';

    protected $table = 'solicitud_comentarios';

    protected $fillable = ['solicitud_id', 'usuario_id', 'rol_autor', 'cuerpo', 'leido_at'];

    protected $casts = ['leido_at' => 'datetime'];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudOrganizador::class, 'solicitud_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
