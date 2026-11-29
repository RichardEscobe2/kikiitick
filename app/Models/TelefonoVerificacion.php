<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Solicitud de verificación de un teléfono con el bot de Telegram. El token y el código solo se guardan como hash. */
class TelefonoVerificacion extends Model
{
    protected $table = 'telefono_verificaciones';

    protected $fillable = [
        'usuario_id', 'telefono_pendiente', 'token_hash', 'chat_id', 'telegram_username', 'contacto_confirmado_at', 'contacto_intentos',
        'codigo_hash', 'intentos', 'codigo_enviado_at', 'codigo_expira_at', 'expires_at', 'verified_at',
    ];

    protected $hidden = ['telefono_pendiente', 'token_hash', 'codigo_hash', 'chat_id'];

    protected function casts(): array
    {
        return [
            'telefono_pendiente' => 'encrypted',
            'intentos' => 'integer',
            'contacto_intentos' => 'integer',
            'contacto_confirmado_at' => 'datetime',
            'codigo_enviado_at' => 'datetime',
            'codigo_expira_at' => 'datetime',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** Sin usar y sin vencer. */
    public function scopeVigentes(Builder $q): Builder
    {
        return $q->whereNull('verified_at')->where('expires_at', '>', now())->where('contacto_intentos', '<', 5);
    }

    /** En qué punto está: abrir el bot, compartir el contacto o escribir el código. */
    public function paso(): string
    {
        return match (true) {
            $this->contacto_confirmado_at !== null => 'codigo',
            $this->chat_id !== null => 'contacto',
            default => 'abrir',
        };
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
