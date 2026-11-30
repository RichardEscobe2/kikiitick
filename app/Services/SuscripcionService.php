<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SolicitudOrganizador;
use App\Models\SolicitudRecinto;
use App\Models\Suscripcion;
use App\Models\Teatro;
use App\Models\User;
use App\Support\Negocio;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Suscripción anual del organizador: de ella salen la comisión por boleto que se congela en cada evento y
 * la vigencia. Una suscripción nace al aprobar una solicitud (alta o ampliación) y cubre solo los recintos
 * aprobados en esa solicitud.
 */
class SuscripcionService
{
    /** Días de anticipación con los que una suscripción pasa a `por_vencer`. */
    public const DIAS_AVISO = 30;

    /** Suscripción vigente del recinto: la vinculada si no venció; si no, la vigente más reciente de su dueño. */
    public function vigenteParaRecinto(Teatro $teatro): ?Suscripcion
    {
        $vinculada = $teatro->suscripcion_id ? Suscripcion::find($teatro->suscripcion_id) : null;
        if ($vinculada && $this->estaVigente($vinculada)) {
            return $vinculada;
        }

        return $this->vigenteDe(User::findOrFail($teatro->usuario_id));
    }

    public function vigenteDe(User $usuario): ?Suscripcion
    {
        // La fecha manda: el comando diario puede no haber corrido todavía y el estatus guardado quedar desfasado.
        return Suscripcion::where('usuario_id', $usuario->id)
            ->whereIn('estatus', ['activa', 'por_vencer'])->whereDate('vigente_hasta', '>=', Negocio::hoy())
            ->orderByDesc('vigente_hasta')->orderByDesc('id')->first();
    }

    /** La más reciente aunque ya haya vencido (para mostrar su estado real en el panel). */
    public function ultimaDe(User $usuario): ?Suscripcion
    {
        return Suscripcion::where('usuario_id', $usuario->id)->orderByDesc('vigente_hasta')->orderByDesc('id')->first();
    }

    public function estaVigente(Suscripcion $s): bool
    {
        return $s->estatus !== 'vencida' && $s->vigente_hasta->copy()->startOfDay()->gte(Negocio::hoy());
    }

    /**
     * Crea la suscripción de una solicitud aprobada y la liga a los recintos materializados.
     * Monto = renta de los recintos aprobados; si alguno no trae renta propia (cotización global heredada),
     * se usa el monto global de la cotización.
     *
     * @param  Collection<int,SolicitudRecinto>  $recintosAprobados
     * @param  Collection<int,Teatro>  $teatros  recintos creados al aprobar
     */
    public function crearDesdeSolicitud(SolicitudOrganizador $solicitud, Collection $recintosAprobados, Collection $teatros): Suscripcion
    {
        $conRenta = $recintosAprobados->every(fn ($r) => $r->renta_anual_cotizada !== null);
        $monto = $conRenta
            ? round((float) $recintosAprobados->sum(fn ($r) => (float) $r->renta_anual_cotizada), 2)
            : (float) $solicitud->monto_anual_cotizado;

        $desde = Negocio::hoy();
        $meses = (int) ($solicitud->meses_contrato ?: config('kikitick.contrato_meses_defecto'));
        $suscripcion = Suscripcion::create([
            'usuario_id' => $solicitud->usuario_id,
            'solicitud_id' => $solicitud->id,
            'monto_anual' => $monto,
            'comision_por_boleto' => (float) ($solicitud->comision_por_boleto_cotizada ?? 0),   // monto fijo heredado
            // RN-21 / RN-22: porcentaje pactado y duración del contrato en meses.
            'comision_porcentaje' => (float) ($solicitud->comision_porcentaje ?? config('kikitick.comision_defecto')),
            'meses_contrato' => $meses,
            'vigente_desde' => $desde,
            'vigente_hasta' => $desde->copy()->addMonths($meses),
            'estatus' => 'activa',
        ]);

        Teatro::whereIn('id', $teatros->pluck('id'))->update(['suscripcion_id' => $suscripcion->id]);

        return $suscripcion;
    }

    /** Estatus que corresponde a una fecha de fin: el último día todavía está vigente. */
    public function estatusPara(CarbonInterface $vigenteHasta, ?CarbonInterface $hoy = null): string
    {
        $hoy ??= Negocio::hoy();
        if ($vigenteHasta->copy()->startOfDay()->lt($hoy->copy()->startOfDay())) {
            return 'vencida';
        }

        return $hoy->copy()->startOfDay()->diffInDays($vigenteHasta->copy()->startOfDay(), false) <= self::DIAS_AVISO ? 'por_vencer' : 'activa';
    }

    /** @return array{por_vencer:int, vencidas:int} cuántas cambiaron de estatus */
    public function actualizarEstatus(?CarbonInterface $hoy = null): array
    {
        $cambios = ['por_vencer' => 0, 'vencidas' => 0];

        Suscripcion::whereIn('estatus', ['activa', 'por_vencer'])->orderBy('id')->each(function (Suscripcion $s) use ($hoy, &$cambios) {
            $nuevo = $this->estatusPara($s->vigente_hasta, $hoy);
            if ($nuevo === $s->estatus) {
                return;
            }
            $s->update(['estatus' => $nuevo]);
            $cambios[$nuevo === 'vencida' ? 'vencidas' : 'por_vencer']++;
        });

        return $cambios;
    }
}
