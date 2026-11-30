<?php

namespace App\Models;

use App\Enums\Rol;
use App\Support\Telefono;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Nombre de la tabla en la base de datos.
     */
    protected $table = 'usuarios';

    /**
     * 🛡️ PROTECCIÓN DE ASIGNACIÓN MASIVA ($fillable)
     */
    protected $fillable = [
        'nombre',
        'correo',
        'telefono',
        'contrasena',
        'rol',
        'estatus_organizador',
        'codigo_verificacion',
        'codigo_expira_en',
        'correo_verificado_at',
        'organizador_padre_id',
        'taquilla_id',
    ];

    /**
     * 🔒 PROTECCIÓN DE CONFIDENCIALIDAD ($hidden)
     */
    protected $hidden = [
        'contrasena',
        'codigo_verificacion',
        'codigo_expira_en',
        'codigo_proposito',
        'codigo_intentos',
        'remember_token',
        'telegram_chat_id',
        'telefono_hash',
        'telegram_telefono_hash',
    ];

    /**
     * Desactivar timestamps por defecto
     */
    public $timestamps = false;

    /**
     * Indica a Laravel cuál es la columna usada para la contraseña.
     */
    public function getAuthPassword()
    {
        return $this->contrasena;
    }

    /** La columna del correo se llama `correo`: sin esto el canal de correo de las notificaciones no envía nada. */
    public function routeNotificationForMail(): ?string
    {
        return $this->correo;
    }

    /** Nombre real de la columna de contraseña (la usa `Auth::logoutOtherDevices()` para volver a cifrarla). */
    public function getAuthPasswordName(): string
    {
        return 'contrasena';
    }

    /**
     * Conversión automática de tipos de datos.
     */
    protected function casts(): array
    {
        return [
            'correo_verificado_at' => 'datetime',
            'contrasena' => 'hashed',
            // PII cifrada en reposo (APP_KEY). Para buscar un número se usa `telefono_hash`.
            'telefono' => 'encrypted',
            'telefono_verificado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // El teléfono se guarda siempre en E.164 y con su huella, venga de donde venga.
        static::saving(function (User $u): void {
            if ($u->isDirty('telefono')) {
                $numero = $u->telefono === null ? null : (Telefono::normalizar($u->telefono) ?? $u->telefono);
                $u->telefono = $numero;
                $u->telefono_hash = $numero === null ? null : Telefono::huella($numero);
            }
        });
    }

    /**
     * Relación: Un usuario organizador puede tener uno o varios teatros/recintos
     */
    public function teatros()
    {
        return $this->hasMany(Teatro::class, 'usuario_id');
    }

    /**
     * Solicitud de contratación más reciente (null si nunca ha solicitado). El historial completo
     * está en solicitudesOrganizador().
     */
    public function solicitudOrganizador()
    {
        return $this->hasOne(SolicitudOrganizador::class, 'usuario_id')->latestOfMany();
    }

    /**
     * Organizador que emplea a esta cuenta de cajero/vendedor (null si no aplica,
     * ej. clientes, admins, o el propio organizador).
     */
    /** Todas las solicitudes del usuario (alta y ampliaciones), la más reciente primero. */
    public function solicitudesOrganizador()
    {
        return $this->hasMany(SolicitudOrganizador::class, 'usuario_id')->orderByDesc('id');
    }

    /** RN-23: una cuenta administradora no puede eliminarse, degradarse ni tener su contraseña restablecida por otro admin. */
    public function esAdministradorProtegido(): bool
    {
        return $this->rol === Rol::Admin->value;
    }

    /** Su solicitud de organizador abierta (RN-25), si la hay: la más reciente de las que impiden abrir otra. */
    public function solicitudAbierta()
    {
        return $this->hasOne(SolicitudOrganizador::class, 'usuario_id')->abiertas()->orderByDesc('id');
    }

    public function esAdmin(): bool
    {
        return $this->rol === Rol::Admin->value;
    }

    /** Organizador con la solicitud ya aprobada (un organizador pendiente o rechazado no gestiona nada). */
    public function esOrganizadorAprobado(): bool
    {
        return $this->rol === Rol::Organizador->value && $this->estatus_organizador === 'aprobado';
    }

    /** Suscripciones anuales del organizador (la más reciente primero). */
    public function suscripciones()
    {
        return $this->hasMany(Suscripcion::class, 'usuario_id')->orderByDesc('vigente_hasta');
    }

    /** Datos para solicitar factura (opcionales). */
    public function datosFiscales()
    {
        return $this->hasOne(DatosFiscales::class, 'usuario_id');
    }

    public function organizadorPadre()
    {
        return $this->belongsTo(User::class, 'organizador_padre_id');
    }

    /**
     * Cuentas de cajero/vendedor que este organizador tiene a su cargo.
     */
    public function cajeros()
    {
        return $this->hasMany(User::class, 'organizador_padre_id');
    }

    /**
     * Taquilla física a la que está asignada esta cuenta de cajero/vendedor.
     */
    public function taquilla(): BelongsTo
    {
        return $this->belongsTo(Taquilla::class, 'taquilla_id');
    }
}
