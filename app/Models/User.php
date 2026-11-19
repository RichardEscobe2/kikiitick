<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Teatro;

class User extends Authenticatable
{
    use SoftDeletes, HasFactory, Notifiable, HasApiTokens;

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
        'rfc',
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
        'remember_token',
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

    /**
     * Conversión automática de tipos de datos.
     */
    protected function casts(): array
    {
        return [
            'correo_verificado_at' => 'datetime',
            'contrasena'           => 'hashed',
        ];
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

    public function esAdmin(): bool
    {
        return $this->rol === \App\Enums\Rol::Admin->value;
    }

    /** Organizador con la solicitud ya aprobada (un organizador pendiente o rechazado no gestiona nada). */
    public function esOrganizadorAprobado(): bool
    {
        return $this->rol === \App\Enums\Rol::Organizador->value && $this->estatus_organizador === 'aprobado';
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
    public function taquilla()
    {
        return $this->belongsTo(Taquilla::class, 'taquilla_id');
    }
}