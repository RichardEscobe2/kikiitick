<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\CorteTaquillaException;
use App\Models\CorteTaquilla;
use App\Models\Taquilla;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * RN-29 · Única fuente de las reglas de arqueo de taquilla (la analítica de `KpiOrganizadorService` no se toca).
 *
 * «Hoy» es el día natural en la zona horaria de la app (S-D1). Se cuentan las ventas de taquilla (con cajero) cuyo dinero sigue en caja.
 * Invariante: total = efectivo + tarjeta (terminal). El efectivo de taquilla es del recinto: solo el organizador dueño cierra
 * cortes; el servidor RECALCULA lo esperado y nunca confía en importes enviados por el cliente.
 */
class ArqueoTaquillaService
{
    public function __construct(private readonly AuditoriaService $auditoria) {}

    /** Ventas pagadas de taquilla del día natural indicado. */
    private function ventasDelDia(CarbonInterface $dia): Builder
    {
        $d = Carbon::parse($dia->toDateString(), config('app.timezone'));

        // Una venta cancelada cuyo dinero aún no se devuelve en mostrador sigue en la caja.
        return DB::table('ventas')->whereIn('ventas.estatus_pago', ['pagado', 'reembolso_pendiente'])->whereNotNull('ventas.vendido_por_usuario_id')
            ->whereBetween('ventas.fecha_venta', [$d->copy()->startOfDay(), $d->copy()->endOfDay()]);
    }

    /** Totales por (taquilla, cajero): ventas, boletos, total, efectivo y terminal. @return array<string,array<string,mixed>> clave «taquilla:cajero» */
    private function agrupar(Builder $ventas): array
    {
        $filas = (clone $ventas)->groupBy('ventas.taquilla_id', 'ventas.vendido_por_usuario_id')
            ->selectRaw("ventas.taquilla_id, ventas.vendido_por_usuario_id as vendedor_id, COUNT(*) as ventas, COALESCE(SUM(ventas.monto_total),0) as total,
                COALESCE(SUM(CASE WHEN ventas.metodo_pago = 'efectivo' THEN ventas.monto_total ELSE 0 END),0) as efectivo,
                COALESCE(SUM(CASE WHEN ventas.metodo_pago = 'tarjeta_fisica' THEN ventas.monto_total ELSE 0 END),0) as tarjeta")->get();
        $boletos = DB::table('detalles_venta')->joinSub((clone $ventas)->select('ventas.id', 'ventas.taquilla_id', 'ventas.vendido_por_usuario_id'), 'v', 'v.id', '=', 'detalles_venta.venta_id')
            ->groupBy('v.taquilla_id', 'v.vendido_por_usuario_id')->selectRaw('v.taquilla_id, v.vendido_por_usuario_id as vendedor_id, COUNT(*) as n')->get()
            ->mapWithKeys(fn ($r) => ["{$r->taquilla_id}:{$r->vendedor_id}" => (int) $r->n]);

        $salida = [];
        foreach ($filas as $f) {
            $k = "{$f->taquilla_id}:{$f->vendedor_id}";
            $salida[$k] = [
                'taquilla_id' => (int) $f->taquilla_id, 'vendedor_id' => (int) $f->vendedor_id, 'ventas' => (int) $f->ventas, 'boletos' => $boletos[$k] ?? 0,
                'total' => round((float) $f->total, 2), 'efectivo' => round((float) $f->efectivo, 2), 'tarjeta' => round((float) $f->tarjeta, 2),
            ];
        }

        return $salida;
    }

    /**
     * RF-30 · «Mis ventas de hoy» del cajero: SOLO lo suyo (la consulta se acota siempre al usuario autenticado).
     *
     * @return array<string,mixed>
     */
    public function resumenDelDia(User $cajero, CarbonInterface $dia): array
    {
        $ventas = $this->ventasDelDia($dia)->where('ventas.vendido_por_usuario_id', $cajero->id);
        $t = (clone $ventas)->selectRaw("COUNT(*) as ordenes, COALESCE(SUM(ventas.monto_total),0) as total,
            COALESCE(SUM(CASE WHEN ventas.metodo_pago = 'efectivo' THEN ventas.monto_total ELSE 0 END),0) as efectivo,
            COALESCE(SUM(CASE WHEN ventas.metodo_pago = 'tarjeta_fisica' THEN ventas.monto_total ELSE 0 END),0) as tarjeta")->first();
        $boletos = (int) DB::table('detalles_venta')->joinSub((clone $ventas)->select('ventas.id'), 'v', 'v.id', '=', 'detalles_venta.venta_id')->count();

        $detalle = (clone $ventas)->join('eventos', 'eventos.id', '=', 'ventas.evento_id')
            ->selectRaw('ventas.id, ventas.fecha_venta, eventos.titulo as evento, ventas.metodo_pago, ventas.monto_total, (SELECT COUNT(*) FROM detalles_venta d WHERE d.venta_id = ventas.id) as boletos')
            ->orderBy('ventas.fecha_venta')->orderBy('ventas.id')->get()
            ->map(fn ($v) => [
                'folio' => 'KT-'.str_pad((string) $v->id, 6, '0', STR_PAD_LEFT), 'hora' => Carbon::parse($v->fecha_venta)->format('H:i'), 'evento' => $v->evento,
                'boletos' => (int) $v->boletos, 'metodo_pago' => $v->metodo_pago, 'total' => round((float) $v->monto_total, 2),
            ])->all();

        $total = round((float) $t->total, 2);
        $efectivo = round((float) $t->efectivo, 2);
        $tarjeta = round((float) $t->tarjeta, 2);

        return [
            'fecha' => Carbon::parse($dia->toDateString())->toDateString(),
            'ordenes' => (int) $t->ordenes, 'boletos' => $boletos,
            'total' => $total, 'efectivo' => $efectivo, 'tarjeta' => $tarjeta,
            // Invariante contable; si no cuadra el cliente lo muestra como aviso técnico, nunca lo oculta.
            'cuadra' => abs($total - ($efectivo + $tarjeta)) < 0.005,
            'ventas' => $detalle,
        ];
    }

    /** Taquillas del organizador dueño del recinto (incluidas las dadas de baja: pueden tener ventas de fechas pasadas). */
    private function taquillasDe(User $organizador, ?int $taquillaId = null)
    {
        return Taquilla::withTrashed()->join('teatros', 'teatros.id', '=', 'taquillas.teatro_id')->where('teatros.usuario_id', $organizador->id)
            ->when($taquillaId, fn ($q) => $q->where('taquillas.id', $taquillaId))
            ->orderBy('teatros.nombre')->orderBy('taquillas.nombre')->get(['taquillas.id', 'taquillas.nombre', 'teatros.nombre as recinto']);
    }

    /**
     * RF-31 · consolidado del día por taquilla y cajero del organizador, con el corte ya cerrado de cada caja (si existe).
     *
     * @return array<string,mixed>
     */
    public function consolidado(User $organizador, CarbonInterface $dia, ?int $taquillaId = null): array
    {
        $taquillas = $this->taquillasDe($organizador, $taquillaId);
        $ids = $taquillas->pluck('id')->all();
        $grupos = $ids ? $this->agrupar($this->ventasDelDia($dia)->whereIn('ventas.taquilla_id', $ids)) : [];
        $fecha = Carbon::parse($dia->toDateString())->toDateString();
        $cortes = CorteTaquilla::where('organizador_id', $organizador->id)->whereDate('fecha', $fecha)->get()->keyBy(fn ($c) => "{$c->taquilla_id}:{$c->vendedor_id}");
        $nombres = User::withTrashed()->whereIn('id', collect($grupos)->pluck('vendedor_id')->unique())->pluck('nombre', 'id');

        $salida = [];
        $granTotal = ['ventas' => 0, 'boletos' => 0, 'total' => 0.0, 'efectivo' => 0.0, 'tarjeta' => 0.0];
        foreach ($taquillas as $t) {
            $cajeros = [];
            $sub = ['ventas' => 0, 'boletos' => 0, 'total' => 0.0, 'efectivo' => 0.0, 'tarjeta' => 0.0];
            foreach ($grupos as $k => $g) {
                if ($g['taquilla_id'] !== $t->id) {
                    continue;
                }
                $c = $cortes[$k] ?? null;
                $cajeros[] = $g + ['nombre' => $nombres[$g['vendedor_id']] ?? 'Cajero', 'corte' => $c ? $this->corteArray($c) : null];
                foreach (array_keys($sub) as $campo) {
                    $sub[$campo] += $g[$campo];
                }
            }
            if (! $cajeros) {
                continue;   // una caja sin ventas ese día no entra al corte
            }
            foreach (array_keys($sub) as $campo) {
                $granTotal[$campo] += $sub[$campo];
            }
            $salida[] = ['taquilla_id' => $t->id, 'nombre' => $t->nombre, 'recinto' => $t->recinto, 'cajeros' => $cajeros, 'totales' => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $sub)];
        }

        return ['fecha' => $fecha, 'taquillas' => $salida, 'totales' => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $granTotal)];
    }

    /**
     * RN-29 · cierra el corte de UNA caja (taquilla + cajero + día): recalcula lo esperado en el servidor, calcula la diferencia
     * (contado − esperado: positiva = sobrante, negativa = faltante) y guarda un registro inmutable.
     *
     * @param  array{fecha:string, taquilla_id:int, vendedor_id:int, efectivo_contado:numeric, observaciones?:?string}  $d
     *
     * @throws CorteTaquillaException 404 taquilla ajena · 422 sin ventas · 409 ya cerrado
     */
    public function cerrarCorte(User $organizador, array $d): CorteTaquilla
    {
        $dia = Carbon::parse($d['fecha'], config('app.timezone'));
        $taquilla = $this->taquillasDe($organizador, (int) $d['taquilla_id'])->first();
        if (! $taquilla) {
            throw new CorteTaquillaException('Taquilla no encontrada.', 404);
        }

        $corte = DB::transaction(function () use ($organizador, $d, $dia, $taquilla) {
            // Serializa los cierres simultáneos de la misma taquilla.
            DB::table('taquillas')->where('id', $taquilla->id)->lockForUpdate()->first();
            $existe = CorteTaquilla::where('taquilla_id', $taquilla->id)->where('vendedor_id', $d['vendedor_id'])->whereDate('fecha', $dia->toDateString())->exists();
            if ($existe) {
                throw new CorteTaquillaException('Esta caja ya tiene su corte cerrado para ese día. Un corte cerrado no se modifica.', 409);
            }

            $g = $this->agrupar($this->ventasDelDia($dia)->where('ventas.taquilla_id', $taquilla->id)->where('ventas.vendido_por_usuario_id', $d['vendedor_id']))["{$taquilla->id}:{$d['vendedor_id']}"] ?? null;
            if (! $g) {
                throw new CorteTaquillaException('Ese cajero no tiene ventas en esa taquilla y día: no hay nada que cortar.', 422, ['vendedor_id' => ['Sin ventas en la fecha indicada.']]);
            }

            $contado = round((float) $d['efectivo_contado'], 2);
            try {
                return CorteTaquilla::create([
                    'organizador_id' => $organizador->id, 'taquilla_id' => $taquilla->id, 'vendedor_id' => $g['vendedor_id'], 'fecha' => $dia->toDateString(),
                    'ventas' => $g['ventas'], 'boletos' => $g['boletos'], 'total_sistema' => $g['total'], 'efectivo_sistema' => $g['efectivo'], 'tarjeta_sistema' => $g['tarjeta'],
                    'efectivo_contado' => $contado, 'diferencia' => round($contado - $g['efectivo'], 2),
                    'observaciones' => filled($d['observaciones'] ?? null) ? trim($d['observaciones']) : null,
                    'cerrado_por' => $organizador->id, 'cerrado_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new CorteTaquillaException('Esta caja ya tiene su corte cerrado para ese día. Un corte cerrado no se modifica.', 409);
            }
        }, attempts: 3);

        $this->auditoria->registrar('AUDITORIA_CORTE', 'Corte de caja cerrado', ['corte_id' => $corte->id, 'taquilla_id' => $corte->taquilla_id, 'vendedor_id' => $corte->vendedor_id, 'fecha' => $corte->fecha->toDateString(), 'diferencia' => (float) $corte->diferencia], 'INFO', $organizador, 'corte_taquilla', $corte->id);

        return $corte->load(['taquilla', 'vendedor']);
    }

    /** Historial paginado de cortes cerrados del organizador (más recientes primero). */
    public function historial(User $organizador, ?string $desde = null, ?string $hasta = null, int $porPagina = 20)
    {
        return CorteTaquilla::with(['taquilla', 'vendedor', 'cerradoPor'])->where('organizador_id', $organizador->id)
            ->when($desde, fn ($q) => $q->whereDate('fecha', '>=', $desde))->when($hasta, fn ($q) => $q->whereDate('fecha', '<=', $hasta))
            ->orderByDesc('fecha')->orderByDesc('id')->paginate($porPagina);
    }

    /** @return array<string,mixed> */
    public function corteArray(CorteTaquilla $c): array
    {
        return [
            'id' => $c->id, 'fecha' => $c->fecha->toDateString(), 'taquilla_id' => $c->taquilla_id, 'taquilla' => $c->relationLoaded('taquilla') ? $c->taquilla?->nombre : null,
            'vendedor_id' => $c->vendedor_id, 'cajero' => $c->relationLoaded('vendedor') ? $c->vendedor?->nombre : null,
            'ventas' => $c->ventas, 'boletos' => $c->boletos, 'total_sistema' => (float) $c->total_sistema, 'efectivo_sistema' => (float) $c->efectivo_sistema, 'tarjeta_sistema' => (float) $c->tarjeta_sistema,
            'efectivo_contado' => (float) $c->efectivo_contado, 'diferencia' => (float) $c->diferencia, 'observaciones' => $c->observaciones,
            'cerrado_por' => $c->relationLoaded('cerradoPor') ? $c->cerradoPor?->nombre : null, 'cerrado_at' => $c->cerrado_at?->toIso8601String(),
        ];
    }
}
