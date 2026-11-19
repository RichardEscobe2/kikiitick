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

    /** @param  array{categoria?:?string,nivel?:?string,usuario_id?:?int,desde?:?string,hasta?:?string}  $f */
    public function scopeFiltrar(\Illuminate\Database\Eloquent\Builder $q, array $f): \Illuminate\Database\Eloquent\Builder
    {
        return $q
            ->when(! empty($f['categoria']), fn ($q) => $q->where('categoria', $f['categoria']))
            ->when(! empty($f['nivel']), fn ($q) => $q->where('nivel', $f['nivel']))
            ->when(! empty($f['usuario_id']), fn ($q) => $q->where('usuario_id', $f['usuario_id']))
            ->when(! empty($f['desde']), fn ($q) => $q->where('ocurrido_en', '>=', \Illuminate\Support\Carbon::parse($f['desde'])->startOfDay()))
            ->when(! empty($f['hasta']), fn ($q) => $q->where('ocurrido_en', '<=', \Illuminate\Support\Carbon::parse($f['hasta'])->endOfDay()));
    }

    public function usuario(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La bitácora de auditoría es de solo inserción.'));
        static::deleting(fn () => throw new LogicException('La bitácora de auditoría es de solo inserción.'));
    }
}
