<?php

namespace App\Models;

use App\Enums\EstatusDocumento;
use App\Enums\EstatusSolicitud;
use App\Enums\TipoDocumento;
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

    /** Nunca salen en un JSON del modelo (los recursos exponen solo lo que cada rol debe ver). */
    protected $hidden = ['aceptacion_ip', 'aceptacion_huella'];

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
        'comision_porcentaje',
        'meses_contrato',
        'datos_bancarios',
        'terminos_version',
        'terminos_aceptados_at',
        'aceptacion_ip',
        'aceptacion_huella',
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
        'comision_porcentaje' => 'decimal:2',
        // Cifrado en reposo (APP_KEY): CLABE, banco y beneficiario, teléfono y datos de pago heredados.
        'datos_bancarios' => 'encrypted:array',
        'datos_bancarios_pago' => 'encrypted',
        'telefono_contacto' => 'encrypted',
        'terminos_aceptados_at' => 'datetime',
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
        return $this->hasMany(SolicitudRecinto::class, 'solicitud_id')->orderBy('id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(SolicitudDocumento::class, 'solicitud_id')->orderBy('id');
    }

    public function comentarios(): HasMany
    {
        return $this->hasMany(SolicitudComentario::class, 'solicitud_id')->orderBy('created_at')->orderBy('id');
    }

    public function esAmpliacion(): bool
    {
        return $this->tipo_solicitud === self::TIPO_AMPLIACION;
    }

    /** RN-30 · recintos que el administrador aún no dictamina (aprobado o rechazado). */
    public function recintosSinDictamen(): int
    {
        $r = $this->relationLoaded('recintos') ? $this->recintos : $this->recintos()->get();

        return $r->where('estatus_revision', 'pendiente')->count();
    }

    public function recintosAprobadosCount(): int
    {
        $r = $this->relationLoaded('recintos') ? $this->recintos : $this->recintos()->get();

        return $r->where('estatus_revision', 'aprobado')->count();
    }

    /** RN-30: se cotiza solo con todos los recintos dictaminados y al menos uno aprobado. */
    public function dictamenCompleto(): bool
    {
        return $this->recintosSinDictamen() === 0 && $this->recintosAprobadosCount() > 0;
    }

    /** Persona moral = RFC de 12 caracteres (la física lleva 13). */
    public function esPersonaMoral(): bool
    {
        return strlen((string) $this->rfc) === 12;
    }

    /**
     * RN-27 · documentos que deben estar VERIFICADOS antes de cotizar: constancia fiscal e identificación oficial siempre,
     * y el acta constitutiva solo si es persona moral.
     *
     * @return list<TipoDocumento>
     */
    public function tiposRequeridos(): array
    {
        // RN-26/RN-27: una ampliación hereda el expediente legal aprobado en el alta; no se vuelve a pedir ningún documento.
        if ($this->esAmpliacion()) {
            return [];
        }

        $tipos = [TipoDocumento::ConstanciaFiscal, TipoDocumento::IdentificacionOficial];
        if ($this->esPersonaMoral()) {
            $tipos[] = TipoDocumento::ActaConstitutiva;
        }

        return $tipos;
    }

    /** @return list<array{tipo:string, presente:bool, estatus:string}> estado de cada documento requerido */
    public function documentosRequeridos(): array
    {
        $docs = $this->relationLoaded('documentos') ? $this->documentos : $this->documentos()->get();

        return array_map(function (TipoDocumento $t) use ($docs) {
            $doc = $docs->firstWhere('tipo', $t->value);

            return ['tipo' => $t->value, 'presente' => $doc !== null, 'estatus' => $doc?->estatus ?? 'faltante'];
        }, $this->tiposRequeridos());
    }

    /** @return list<string> tipos requeridos que aún no están verificados */
    public function documentosPendientes(): array
    {
        return array_values(array_map(fn ($d) => $d['tipo'], array_filter($this->documentosRequeridos(), fn ($d) => $d['estatus'] !== EstatusDocumento::Verificado->value)));
    }

    public function puedeCotizar(): bool
    {
        return $this->documentosPendientes() === [] && $this->dictamenCompleto();
    }

    /** Referencia de pago estable derivada del folio (no se guarda ni se edita): KT-000123. */
    public function referenciaPago(): string
    {
        return 'KT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function estaAbierta(): bool
    {
        return in_array($this->estatus, self::ABIERTAS, true);
    }
}
