<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Solicitud de verificación de un teléfono con el bot de Telegram. El token y el código solo se guardan como huella. */
class TelefonoVerificacion extends Model
{
    protected $table = 'telefono_verificaciones';

    protected $fillable = ['usuario_id', 'telefono_pendiente', 'token_hash', 'codigo_otp_hash', 'intentos', 'chat_id', 'expires_at', 'verified_at'];

    protected $hidden = ['telefono_pendiente', 'token_hash', 'codigo_otp_hash', 'chat_id'];

    protected function casts(): array
    {
        return [
            'telefono_pendiente' => 'encrypted',
            'intentos' => 'integer',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** Sin usar, sin vencer y con intentos disponibles. */
    public function scopeVigentes(Builder $q): Builder
    {
        return $q->whereNull('verified_at')->where('expires_at', '>', now())->where('intentos', '<', 5);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
