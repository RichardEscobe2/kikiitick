<?php

namespace App\Services;

use App\Models\User;
use App\Support\Negocio;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * KPIs del dashboard del organizador (financieros, pérdidas/mermas, recintos y ocupación, personal).
 *
 * Alcance: SOLO los recintos del organizador (el admin ve todos) y, opcionalmente, un recinto o un evento.
 * Rango de fechas `desde`/`hasta` (inclusive):
 *  - sobre `ventas.fecha_venta` en dinero, boletos, pérdidas por ventas y rendimiento de personal;
 *  - sobre `accesos.escaneado_at` en validaciones;
 *  - sobre `eventos.fecha_hora` en el inventario (ocupación, aforo no vendido, reservas expiradas), porque
 *    el inventario no tiene fecha propia: se mide por los eventos que ocurren en el periodo.
 * El dinero sale de `ventas`/`detalles_venta` (valores congelados al vender). Solo consultas portables (SQLite/MySQL).
 */
class KpiOrganizadorService
{
    /**
     * @param  array{desde?:?string,hasta?:?string,evento_id?:?int|string,teatro_id?:?int|string}  $f
     * @return array<string,mixed>|null null si el recinto o evento pedido no está en el alcance del usuario
     */
    public function calcular(User $user, array $f = []): ?array
    {
        // Los días pedidos son del negocio: a `ventas` y `accesos` (instantes UTC) se les aplica el rango equivalente.
        $diaDesde = ! empty($f['desde']) ? Carbon::parse($f['desde'])->toDateString() : null;
        $diaHasta = ! empty($f['hasta']) ? Carbon::parse($f['hasta'])->toDateString() : null;
        $desde = $diaDesde ? Negocio::inicioDelDia($diaDesde) : null;
        $hasta = $diaHasta ? Negocio::finDelDia($diaHasta) : null;

        // ── Alcance: recintos y eventos del organizador ──────────────────────────
        $teatros = DB::table('teatros')->when($user->rol !== 'admin', fn ($q) => $q->where('usuario_id', $user->id))->get();
        if (! empty($f['teatro_id'])) {
            $teatros = $teatros->where('id', (int) $f['teatro_id'])->values();
            if ($teatros->isEmpty()) {
                return null;
            }
        }
        $teatroIds = $teatros->pluck('id')->all();

        $eventos = DB::table('eventos')->whereIn('teatro_id', $teatroIds)->get();
        if (! empty($f['evento_id'])) {
            $eventos = $eventos->where('id', (int) $f['evento_id'])->values();
            if ($eventos->isEmpty()) {
                return null;
            }
        }
        $eventoIds = $eventos->pluck('id')->all();

        // Eventos cuyo inventario entra al periodo.
        $eventosPeriodo = $eventos->filter(function ($e) use ($diaDesde, $diaHasta) {
            $dia = substr((string) $e->fecha_hora, 0, 10);   // hora de pared: su día ya es el del negocio

            // Un evento cancelado no aporta aforo ni ocupación.
            return $e->estatus !== 'cancelado' && (! $diaDesde || $dia >= $diaDesde) && (! $diaHasta || $dia <= $diaHasta);
        })->values();
        $idsPeriodo = $eventosPeriodo->pluck('id')->all();

        $ventas = fn () => DB::table('ventas')->whereIn('ventas.evento_id', $eventoIds)
            ->when($desde, fn ($q) => $q->where('ventas.fecha_venta', '>=', $desde))
            ->when($hasta, fn ($q) => $q->where('ventas.fecha_venta', '<=', $hasta));
        $boletosDe = fn ($ventasQuery) => (int) DB::table('detalles_venta')
            ->whereIn('venta_id', (clone $ventasQuery)->select('ventas.id'))->sum('cantidad');

        return [
            'filtros' => [
                'desde' => $diaDesde, 'hasta' => $diaHasta,
                'evento_id' => ! empty($f['evento_id']) ? (int) $f['evento_id'] : null,
                'teatro_id' => ! empty($f['teatro_id']) ? (int) $f['teatro_id'] : null,
            ],
            'financieros' => $this->financieros($ventas, $boletosDe),
            'perdidas' => $this->perdidas($ventas, $boletosDe, $eventosPeriodo, $idsPeriodo),
            'ocupacion' => $this->ocupacion($teatros, $eventosPeriodo, $idsPeriodo),
            'personal' => $this->personal($teatros, $teatroIds, $eventoIds, $ventas, $desde, $hasta),
        ];
    }

    // ── 1. Financieros ───────────────────────────────────────────────────────────

    private function financieros(callable $ventas, callable $boletosDe): array
    {
        $pagadas = fn () => $ventas()->where('ventas.estatus_pago', 'pagado');
        $t = $pagadas()->selectRaw('COUNT(*) ordenes, COALESCE(SUM(monto_total),0) brutos, COALESCE(SUM(total_comisiones),0) comisiones, COALESCE(SUM(monto_neto),0) neto')->first();
        $boletos = $boletosDe($pagadas());

        $canal = function (bool $taquilla) use ($pagadas, $boletosDe) {
            $q = $pagadas();
            $taquilla ? $q->whereNotNull('ventas.vendido_por_usuario_id') : $q->whereNull('ventas.vendido_por_usuario_id');

            return [
                'ordenes' => (int) (clone $q)->count(),
                'boletos' => $boletosDe($q),
                'total' => round((float) (clone $q)->sum('ventas.monto_total'), 2),
            ];
        };

        return [
            'ordenes' => (int) $t->ordenes,
            'boletos' => $boletos,
            'ingresos_brutos' => round((float) $t->brutos, 2),
            'comisiones_plataforma' => round((float) $t->comisiones, 2),
            'ingreso_neto' => round((float) $t->neto, 2),
            'ticket_promedio' => $t->ordenes > 0 ? round((float) $t->brutos / $t->ordenes, 2) : 0.0,
            'boleto_promedio' => $boletos > 0 ? round((float) $t->neto / $boletos, 2) : 0.0,
            'canales' => ['online' => $canal(false), 'taquilla' => $canal(true)],
        ];
    }

    // ── 2. Pérdidas / mermas (costo de oportunidad) ──────────────────────────────

    private function perdidas(callable $ventas, callable $boletosDe, Collection $eventosPeriodo, array $idsPeriodo): array
    {
        $porEstatus = function (string $estatus) use ($ventas, $boletosDe) {
            $q = $ventas()->where('ventas.estatus_pago', $estatus);

            return [
                'ordenes' => (int) (clone $q)->count(),
                'boletos' => $boletosDe($q),
                'monto' => round((float) (clone $q)->sum('ventas.monto_total'), 2),
            ];
        };
        $canceladas = $porEstatus('cancelado');
        $fallidas = $porEstatus('fallido');

        // Reservas que vencieron sin concretarse: las ya liberadas (contador) + las vencidas aún sin liberar.
        $acumuladas = (int) DB::table('asientos_evento')->whereIn('evento_id', $idsPeriodo)->sum('reservas_expiradas');
        $vencidas = (int) DB::table('asientos_evento')->whereIn('evento_id', $idsPeriodo)
            ->where('estado', 'reservado')->where('reservado_hasta', '<', now())->count();

        // Aforo no vendido: butacas vendibles que quedaron libres en eventos ya finalizados.
        $finalizados = $eventosPeriodo->where('estatus', 'finalizado')->pluck('id')->all();
        $libres = DB::table('asientos_evento as ae')
            ->join('zonas_evento as ze', 'ze.id', '=', 'ae.zona_evento_id')
            ->whereIn('ae.evento_id', $finalizados)->where('ze.precio_base', '>', 0)
            ->where(fn ($q) => $q->where('ae.estado', 'disponible')
                ->orWhere(fn ($s) => $s->where('ae.estado', 'reservado')->where('ae.reservado_hasta', '<', now())))
            ->selectRaw('COUNT(*) boletos, COALESCE(SUM(ze.precio_base),0) monto')->first();

        $oportunidad = round((float) $libres->monto, 2);

        return [
            'ventas_canceladas' => $canceladas,
            'ventas_fallidas' => $fallidas,
            'reservas_expiradas' => ['liberadas' => $acumuladas, 'vencidas_sin_liberar' => $vencidas, 'total' => $acumuladas + $vencidas],
            'aforo_no_vendido' => ['eventos_finalizados' => count($finalizados), 'boletos' => (int) $libres->boletos, 'monto_potencial' => $oportunidad],
            // Dinero que no se concretó: órdenes caídas + lo que dejó de venderse en eventos terminados.
            'costo_oportunidad_total' => round($canceladas['monto'] + $fallidas['monto'] + $oportunidad, 2),
        ];
    }

    // ── 3. Recintos y ocupación ──────────────────────────────────────────────────

    private function ocupacion(Collection $teatros, Collection $eventosPeriodo, array $idsPeriodo): array
    {
        $ahora = now();
        $inv = DB::table('asientos_evento as ae')
            ->leftJoin('zonas_evento as ze', 'ze.id', '=', 'ae.zona_evento_id')
            ->whereIn('ae.evento_id', $idsPeriodo)
            ->groupBy('ae.evento_id')
            ->selectRaw('ae.evento_id,
                SUM(CASE WHEN ze.precio_base > 0 THEN 1 ELSE 0 END) capacidad,
                SUM(CASE WHEN ae.estado = ? THEN 1 ELSE 0 END) vendidos,
                SUM(CASE WHEN ae.estado = ? AND ae.reservado_hasta >= ? THEN 1 ELSE 0 END) reservados', ['vendido', 'reservado', $ahora])
            ->get()->keyBy('evento_id');

        $tasa = fn (int $vendidos, int $capacidad) => $capacidad > 0 ? round($vendidos * 100 / $capacidad, 2) : 0.0;

        $porEvento = $eventosPeriodo->map(function ($e) use ($inv, $tasa) {
            $i = $inv->get($e->id);
            [$cap, $ven, $res] = [(int) ($i->capacidad ?? 0), (int) ($i->vendidos ?? 0), (int) ($i->reservados ?? 0)];

            return [
                'evento_id' => $e->id, 'titulo' => $e->titulo, 'teatro_id' => $e->teatro_id, 'estatus' => $e->estatus,
                'fecha_hora' => Negocio::isoDePared($e->fecha_hora), 'capacidad_publicada' => $cap, 'vendidos' => $ven, 'reservados' => $res,
                'disponibles' => max(0, $cap - $ven - $res), 'tasa_ocupacion' => $tasa($ven, $cap),
            ];
        })->values();

        $layouts = DB::table('layouts_recinto')->whereIn('id', $teatros->pluck('layout_activo_id')->filter())->get()->keyBy('id');
        $porRecinto = $teatros->whereNull('deleted_at')->map(function ($t) use ($porEvento, $layouts, $tasa) {
            $evs = $porEvento->where('teatro_id', $t->id);
            [$cap, $ven] = [(int) $evs->sum('capacidad_publicada'), (int) $evs->sum('vendidos')];
            $layout = $t->layout_activo_id ? $layouts->get($t->layout_activo_id) : null;

            return [
                'teatro_id' => $t->id, 'nombre' => $t->nombre, 'ubicacion' => $t->ubicacion, 'capacidad_total' => (int) $t->capacidad_total,
                'estatus' => 'activo', 'layout_activo' => $layout ? ['version' => $layout->version, 'estado' => $layout->estado] : null,
                'eventos' => $evs->count(), 'capacidad_publicada' => $cap, 'vendidos' => $ven, 'tasa_ocupacion' => $tasa($ven, $cap),
            ];
        })->values();

        $capTotal = (int) $porEvento->sum('capacidad_publicada');
        $venTotal = (int) $porEvento->sum('vendidos');

        return [
            'capacidad_publicada' => $capTotal, 'vendidos' => $venTotal, 'tasa_global' => $tasa($venTotal, $capTotal),
            'por_recinto' => $porRecinto, 'por_evento' => $porEvento,
        ];
    }

    // ── 4. Personal y taquillas ──────────────────────────────────────────────────

    private function personal(Collection $teatros, array $teatroIds, array $eventoIds, callable $ventas, ?Carbon $desde, ?Carbon $hasta): array
    {
        $duenos = $teatros->pluck('usuario_id')->unique()->all();

        // Ventas de taquilla pagadas, agrupadas por vendedor y por caja.
        $ventasPor = function (string $columna) use ($ventas) {
            $base = fn () => $ventas()->where('ventas.estatus_pago', 'pagado')->whereNotNull("ventas.{$columna}");
            $montos = $base()->groupBy("ventas.{$columna}")
                ->selectRaw("ventas.{$columna} as clave, COUNT(*) ordenes, COALESCE(SUM(ventas.monto_total),0) monto")->get()->keyBy('clave');
            $boletos = DB::table('detalles_venta')->join('ventas', 'ventas.id', '=', 'detalles_venta.venta_id')
                ->whereIn('ventas.id', $base()->select('ventas.id'))->groupBy("ventas.{$columna}")
                ->selectRaw("ventas.{$columna} as clave, COALESCE(SUM(detalles_venta.cantidad),0) boletos")->get()->keyBy('clave');

            return [$montos, $boletos];
        };

        $accesos = fn () => DB::table('accesos')->join('ventas', 'ventas.id', '=', 'accesos.venta_id')
            ->whereIn('ventas.evento_id', $eventoIds)->where('accesos.estatus', 'validado')
            ->when($desde, fn ($q) => $q->where('accesos.escaneado_at', '>=', $desde))
            ->when($hasta, fn ($q) => $q->where('accesos.escaneado_at', '<=', $hasta));

        // — por vendedor —
        [$montosV, $boletosV] = $ventasPor('vendido_por_usuario_id');
        $validacionesV = $accesos()->whereNotNull('accesos.validado_por_usuario_id')->groupBy('accesos.validado_por_usuario_id')
            ->selectRaw('accesos.validado_por_usuario_id as clave, COUNT(*) n')->pluck('n', 'clave');

        $vendedores = DB::table('usuarios')->leftJoin('taquillas', 'taquillas.id', '=', 'usuarios.taquilla_id')
            ->where('usuarios.rol', 'vendedor')->whereIn('usuarios.organizador_padre_id', $duenos)
            ->orderBy('usuarios.id')
            ->get(['usuarios.id', 'usuarios.nombre', 'usuarios.correo', 'usuarios.taquilla_id', 'taquillas.nombre as taquilla', 'usuarios.deleted_at'])
            ->map(fn ($u) => [
                'vendedor_id' => $u->id, 'nombre' => $u->nombre, 'correo' => $u->correo, 'taquilla_id' => $u->taquilla_id,
                'taquilla' => $u->taquilla, 'activo' => $u->deleted_at === null,
                'ventas' => (int) ($montosV[$u->id]->ordenes ?? 0), 'boletos' => (int) ($boletosV[$u->id]->boletos ?? 0),
                'monto_vendido' => round((float) ($montosV[$u->id]->monto ?? 0), 2),
                'validaciones' => (int) ($validacionesV[$u->id] ?? 0),
            ])->values();

        // — por taquilla (caja) —
        [$montosT, $boletosT] = $ventasPor('taquilla_id');
        $validacionesT = $accesos()->join('usuarios', 'usuarios.id', '=', 'accesos.validado_por_usuario_id')
            ->whereNotNull('usuarios.taquilla_id')->groupBy('usuarios.taquilla_id')
            ->selectRaw('usuarios.taquilla_id as clave, COUNT(*) n')->pluck('n', 'clave');

        $taquillas = DB::table('taquillas')->whereIn('teatro_id', $teatroIds)->whereNull('deleted_at')->orderBy('id')->get()
            ->map(fn ($t) => [
                'taquilla_id' => $t->id, 'nombre' => $t->nombre, 'teatro_id' => $t->teatro_id, 'activa' => (bool) $t->activa,
                'ventas' => (int) ($montosT[$t->id]->ordenes ?? 0), 'boletos' => (int) ($boletosT[$t->id]->boletos ?? 0),
                'monto_vendido' => round((float) ($montosT[$t->id]->monto ?? 0), 2),
                'validaciones' => (int) ($validacionesT[$t->id] ?? 0),
            ])->values();

        // — personal de acceso (puerta): quién validó cuántos boletos —
        $acceso = DB::table('usuarios')->where('rol', 'acceso')->whereIn('organizador_padre_id', $duenos)->orderBy('usuarios.id')
            ->get(['id', 'nombre', 'correo', 'deleted_at'])
            ->map(fn ($u) => [
                'usuario_id' => $u->id, 'nombre' => $u->nombre, 'correo' => $u->correo, 'activo' => $u->deleted_at === null,
                'validaciones' => (int) ($validacionesV[$u->id] ?? 0),
            ])->values();

        return ['vendedores' => $vendedores, 'taquillas' => $taquillas, 'acceso' => $acceso];
    }
}
