<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SolicitudOrganizador;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SolicitudOrganizador */
final class SolicitudResource extends JsonResource
{
    private bool $conPlano = false;

    public function conPlano(bool $si = true): self
    {
        $this->conPlano = $si;

        return $this;
    }

    /** Solicitud completa lista para responder: relaciones cargadas y resuelta a array. */
    public static function completa(SolicitudOrganizador $s, bool $conPlano = false): array
    {
        $s->loadMissing(['usuario:id,nombre,correo,rol,estatus_organizador', 'recintos', 'documentos']);

        return (new self($s))->conPlano($conPlano)->resolve();
    }

    public function toArray(Request $request): array
    {
        $monto = $this->monto_anual_cotizado !== null ? (float) $this->monto_anual_cotizado : null;
        $iva = $monto !== null ? round($monto * (float) config('kikitick.iva'), 2) : null;

        return [
            'id' => $this->id,
            'tipo_solicitud' => $this->tipo_solicitud,
            'estatus' => $this->estatus,
            'created_at' => $this->created_at?->toIso8601String(),
            'solicitante' => $this->whenLoaded('usuario', fn () => $this->usuario ? [
                'id' => $this->usuario->id, 'nombre' => $this->usuario->nombre, 'correo' => $this->usuario->correo,
                'rol' => $this->usuario->rol, 'estatus_organizador' => $this->usuario->estatus_organizador,
            ] : null),
            // Datos fiscales
            'razon_social' => $this->razon_social,
            'rfc' => $this->rfc,
            'regimen_fiscal' => $this->regimen_fiscal,
            'domicilio_fiscal' => $this->domicilio_fiscal,
            'codigo_postal_fiscal' => $this->codigo_postal_fiscal,
            'representante_legal' => $this->representante_legal,
            'telefono_contacto' => $this->telefono_contacto,
            'correo_facturacion' => $this->correo_facturacion,
            'descripcion' => $this->descripcion,
            // Cotización
            'monto_anual_cotizado' => $monto,
            'iva' => $iva,
            'total_con_iva' => $monto !== null ? round($monto + $iva, 2) : null,
            'comision_por_boleto_cotizada' => $this->comision_por_boleto_cotizada !== null ? (float) $this->comision_por_boleto_cotizada : null,
            'comision_porcentaje' => $this->comision_porcentaje !== null ? (float) $this->comision_porcentaje : null,
            'meses_contrato' => $this->meses_contrato,
            'datos_bancarios' => $this->datos_bancarios,
            'referencia_pago' => $this->referenciaPago(),
            'notas_cotizacion' => $this->notas_cotizacion,
            'cotizada_at' => $this->cotizada_at?->toIso8601String(),
            'cotizacion_vigente_hasta' => $this->cotizacion_vigente_hasta?->toIso8601String(),
            'cotizacion_vencida' => $this->estatus === SolicitudOrganizador::COTIZADA && (bool) $this->cotizacion_vigente_hasta?->isPast(),
            'aceptada_cliente_at' => $this->aceptada_cliente_at?->toIso8601String(),
            // RN-28: evidencia de la aceptación formal. La IP y la huella completa solo las ve el administrador.
            'aceptacion' => $this->terminos_aceptados_at ? array_filter([
                'terminos_version' => $this->terminos_version,
                'aceptada_en' => $this->terminos_aceptados_at->toIso8601String(),
                'huella' => $this->aceptacion_huella ? substr($this->aceptacion_huella, 0, 16) : null,
                'ip' => $request->user()?->esAdmin() ? $this->aceptacion_ip : null,
            ], fn ($v) => $v !== null) : null,
            // RN-27: requisitos para cotizar (el servidor es la puerta; el cliente solo lo muestra).
            'documentos_requeridos' => $this->whenLoaded('documentos', fn () => $this->documentosRequeridos()),
            'documentos_heredados' => $this->esAmpliacion(),
            'puede_cotizar' => $this->whenLoaded('documentos', fn () => $this->whenLoaded('recintos', fn () => $this->puedeCotizar())),
            // RN-30: el dictamen de recintos precede a la cotización.
            'recintos_sin_dictamen' => $this->whenLoaded('recintos', fn () => $this->recintosSinDictamen()),
            // Pago y contrato
            'datos_bancarios_pago' => $this->datos_bancarios_pago,
            'pago_reportado_at' => $this->pago_reportado_at?->toIso8601String(),
            'pago_confirmado_at' => $this->pago_confirmado_at?->toIso8601String(),
            // Cierre
            'motivo_rechazo' => $this->motivo_rechazo,
            'cerrada_por' => $this->cerrada_por,
            'resuelta_at' => $this->resuelta_at?->toIso8601String(),
            'sla' => $this->sla(),
            'recintos' => $this->whenLoaded('recintos', fn () => $this->recintos
                ->map(fn ($r) => (new SolicitudRecintoResource($r))->conPlano($this->conPlano)->resolve())->values()),
            'documentos' => $this->whenLoaded('documentos', fn () => DocumentoResource::collection($this->documentos)->resolve()),
        ];
    }

    /** Compromiso de respuesta: solo corre mientras la solicitud espera cotización. */
    private function sla(): ?array
    {
        if ($this->estatus !== SolicitudOrganizador::PENDIENTE_COTIZACION || ! $this->created_at) {
            return null;
        }

        $limite = $this->created_at->copy()->addHours((int) config('kikitick.sla_cotizacion_horas'));

        return [
            'horas_limite' => (int) config('kikitick.sla_cotizacion_horas'),
            'vence_en' => $limite->toIso8601String(),
            'horas_restantes' => max(0, (int) round(now()->diffInMinutes($limite, false) / 60)),
            'vencido' => $limite->isPast(),
        ];
    }
}
