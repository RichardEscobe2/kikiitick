<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Bitácora de solo inserción: una vez escrita, una fila no se edita ni se borra desde la aplicación. */
class AuditoriaEvento extends Model
{
    public const UPDATED_AT = null;
    public const CREATED_AT = null;

    public $timestamps = false;

    protected $table = 'auditoria_eventos';

    protected $fillable = ['ocurrido_en', 'nivel', 'categoria', 'accion', 'usuario_id', 'rol', 'ip', 'entidad_tipo', 'entidad_id', 'contexto'];

    protected $casts = ['ocurrido_en' => 'datetime', 'contexto' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La bitácora de auditoría es de solo inserción.'));
        static::deleting(fn () => throw new LogicException('La bitácora de auditoría es de solo inserción.'));
    }
}
