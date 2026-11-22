<?php

namespace App\Models;

use App\Enums\EstatusSolicitud;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Expediente de contratación SaaS (renta anual por recinto): datos fiscales, cotización y N recintos.
 * Máquina de estados: pendiente_cotizacion → cotizada → en_espera_pago → aprobada | rechazada.
 */
class SolicitudOrganizador extends Model
{
    public const TIPO_ALTA = 'alta_organizador';

    public const TIPO_AMPLIACION = 'ampliacion_recintos';

    public const PENDIENTE_COTIZACION = EstatusSolicitud::PendienteCotizacion->value;

    public const COTIZADA = EstatusSolicitud::Cotizada->value;

    public const EN_ESPERA_PAGO = EstatusSolicitud::EnEsperaPago->value;

    public const APROBADA = EstatusSolicitud::Aprobada->value;

    public const RECHAZADA = EstatusSolicitud::Rechazada->value;

    /** Estados en los que la solicitud sigue abierta (el usuario no puede abrir otra). */
    public const ABIERTAS = [self::PENDIENTE_COTIZACION, self::COTIZADA, self::EN_ESPERA_PAGO];

    protected $table = 'solicitudes_organizador';

    protected $fillable = [
        'usuario_id',
        'tipo_solicitud',
        'estatus',
        'razon_social',
        'rfc',
        'regimen_fiscal',
        'domicilio_fiscal',
        'codigo_postal_fiscal',
        'representante_legal',
        'telefono_contacto',
        'correo_facturacion',
        'descripcion',
        'monto_anual_cotizado',
        'comision_por_boleto_cotizada',
        'notas_cotizacion',
        'cotizada_at',
        'cotizacion_vigente_hasta',
        'cerrada_por',
        'pago_reportado_at',
        'pago_confirmado_at',
        'pago_confirmado_por',
        'datos_bancarios_pago',
        'aceptada_cliente_at',
        'resuelta_at',
        'motivo_rechazo',
    ];

    protected $casts = [
        'monto_anual_cotizado' => 'decimal:2',
        'comision_por_boleto_cotizada' => 'decimal:2',
        'cotizada_at' => 'datetime',
        'cotizacion_vigente_hasta' => 'datetime',
        'pago_reportado_at' => 'datetime',
        'pago_confirmado_at' => 'datetime',
        'aceptada_cliente_at' => 'datetime',
        'resuelta_at' => 'datetime',
    ];

    /** Única definición de «solicitud abierta» (RN-25): la que impide abrir otra. */
    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->whereIn('estatus', self::ABIERTAS);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function recintos(): HasMany
    {
        return $this->hasMany(SolicitudRecinto::class, 'solicitud_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(SolicitudDocumento::class, 'solicitud_id');
    }

    public function estaAbierta(): bool
    {
        return in_array($this->estatus, self::ABIERTAS, true);
    }
}
