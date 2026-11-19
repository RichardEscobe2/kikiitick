<?php

namespace App\Http\Controllers;

use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\Teatro;
use App\Models\ZonaEvento;
use App\Services\KpiOrganizadorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Métricas por evento para el organizador/admin. Fuente de verdad:
 *  - DINERO y boletos: `ventas.evento_id` + `detalles_venta` (una fila por butaca con precio, comisión
 *    y zona CONGELADOS al vender) → un reporte de un evento pasado no cambia si luego se edita una
 *    zona, una tarifa o el recinto.
 *  - OCUPACIÓN: `asientos_evento` (inventario materializado al crear el evento) contra la capacidad
 *    física del plano que el evento fijó.
 * Solo consultas portables (SQLite en tests / MySQL en producción).
 */
class DashboardOrganizadorController extends Controller
{
    private function eventoAutorizado($user, $id): ?Evento
    {
        $q = Evento::query();
        if ($user->rol !== 'admin') {
            $q->whereIn('teatro_id', Teatro::where('usuario_id', $user->id)->select('id'));
        }

        return $q->find($id);
    }

    /**
     * GET /api/organizador/dashboard — KPIs consolidados del organizador (o del admin) sobre SUS recintos:
     * financieros, pérdidas/mermas, ocupación por recinto/evento y rendimiento de personal y taquillas.
     * Filtros opcionales: desde, hasta, evento_id, teatro_id (ver KpiOrganizadorService).
     */
    public function resumen(Request $request, KpiOrganizadorService $kpis)
    {
        $filtros = $request->validate([
            'desde'     => 'nullable|date',
            'hasta'     => 'nullable|date|after_or_equal:desde',
            'evento_id' => 'nullable|integer',
            'teatro_id' => 'nullable|integer',
        ]);

        $datos = $kpis->calcular($request->user(), $filtros);

        return $datos === null
            ? response()->json(['message' => 'Recinto o evento no encontrado o no autorizado.'], 404)
            : response()->json($datos);
    }

    public function show(Request $request, $id)
    {
        $evento = $this->eventoAutorizado($request->user(), $id);
        if (! $evento) {
            return response()->json(['message' => 'Evento no encontrado o no autorizado.'], 404);
        }

        return response()->json($this->calcular($evento));
    }

    public function exportar(Request $request, $id)
    {
        $evento = $this->eventoAutorizado($request->user(), $id);
        if (! $evento) {
            return response()->json(['message' => 'Evento no encontrado o no autorizado.'], 404);
        }

        $d = $this->calcular($evento);
        $nombre = 'dashboard-evento-' . $evento->id . '.csv';

        return response()->streamDownload(function () use ($d) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
            $limpiar = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v; // anti CSV-injection
            fputcsv($out, ['Evento', $limpiar($d['evento']['titulo']), 'Estatus', $d['evento']['estatus']]);
            fputcsv($out, []);
            fputcsv($out, ['Ingresos brutos', 'Comisiones', 'Ingreso neto']);
            fputcsv($out, [$d['ingresos']['brutos'], $d['ingresos']['comisiones'], $d['ingresos']['neto']]);
            fputcsv($out, []);
            fputcsv($out, ['Capacidad', 'Vendidos', 'Reservados', 'Disponibles', 'No vendibles']);
            fputcsv($out, [$d['ocupacion']['total'], $d['ocupacion']['vendidos'], $d['ocupacion']['reservados'], $d['ocupacion']['disponibles'], $d['ocupacion']['no_vendibles']]);
            fputcsv($out, []);
            fputcsv($out, ['Zona', 'Precio base', 'Capacidad', 'Vendidos', 'Reservados', 'Disponibles', 'Recaudado']);
            foreach ($d['por_zona'] as $z) {
                fputcsv($out, [$limpiar($z['zona']), $z['precio_base'], $z['capacidad'], $z['vendidos'], $z['reservados'], $z['disponibles'], $z['recaudado']]);
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function calcular(Evento $evento): array
    {
        $ahora = Carbon::now();
        $pagadas = fn () => DB::table('ventas')->where('evento_id', $evento->id)->where('estatus_pago', 'pagado');

        // ── Dinero (snapshots) ──
        $tot = $pagadas()->selectRaw('COALESCE(SUM(monto_neto),0) neto, COALESCE(SUM(total_comisiones),0) comisiones, COALESCE(SUM(monto_total),0) brutos')->first();

        $canal = function (bool $taquilla) use ($pagadas) {
            $q = $pagadas();
            $taquilla ? $q->whereNotNull('vendido_por_usuario_id') : $q->whereNull('vendido_por_usuario_id');
            $ids = (clone $q)->pluck('id');

            return [
                'ordenes' => $ids->count(),
                'boletos' => $ids->isEmpty() ? 0 : (int) DB::table('detalles_venta')->whereIn('venta_id', $ids)->sum('cantidad'),
                'total'   => (float) (clone $q)->sum('monto_total'),
            ];
        };

        // ── Ocupación: inventario real contra la capacidad física del plano fijado ──
        $zonas = ZonaEvento::where('evento_id', $evento->id)->orderBy('orden')->get();
        $zonasById = $zonas->keyBy('id');
        $inventario = AsientoEvento::where('evento_id', $evento->id)->get(['zona_evento_id', 'estado', 'reservado_hasta']);

        $capacidadFisica = $evento->layout_id
            ? Asiento::where('layout_id', $evento->layout_id)->where('tipo', 'asiento')->count()
            : $inventario->count();
        $capacidad = max($capacidadFisica, $inventario->count());

        $clasificar = function ($seat) use ($zonasById, $ahora): string {
            $zona = $seat->zona_evento_id ? $zonasById->get($seat->zona_evento_id) : null;
            if ($seat->estado === 'vendido') {
                return 'vendidos';
            }
            if ($seat->estado === 'reservado' && (! $seat->reservado_hasta || $seat->reservado_hasta->gte($ahora))) {
                return 'reservados';
            }
            // Libre (o reserva vencida): solo cuenta como disponible si es vendible (zona con tarifa > 0).
            return ($zona && (float) $zona->precio_base > 0) ? 'disponibles' : 'no_vendibles';
        };

        $ocupacion = ['vendidos' => 0, 'reservados' => 0, 'disponibles' => 0, 'no_vendibles' => 0];
        $porZonaConteo = [];
        foreach ($inventario as $seat) {
            $clase = $clasificar($seat);
            $ocupacion[$clase]++;
            if ($seat->zona_evento_id) {
                $porZonaConteo[$seat->zona_evento_id][$clase] = ($porZonaConteo[$seat->zona_evento_id][$clase] ?? 0) + 1;
            }
        }
        // Butacas del plano que nunca llegaron a tener fila de inventario tampoco son vendibles.
        $ocupacion['no_vendibles'] += max(0, $capacidad - $inventario->count());

        // ── Por zona: recaudado desde los snapshots de las líneas de venta ──
        $recaudado = DB::table('detalles_venta')
            ->join('ventas', 'ventas.id', '=', 'detalles_venta.venta_id')
            ->where('ventas.evento_id', $evento->id)->where('ventas.estatus_pago', 'pagado')
            ->selectRaw('detalles_venta.zona_evento_id as zona_id, COALESCE(SUM(detalles_venta.subtotal),0) total')
            ->groupBy('detalles_venta.zona_evento_id')->pluck('total', 'zona_id');

        $porZona = $zonas->map(function ($z) use ($porZonaConteo, $recaudado) {
            $c = $porZonaConteo[$z->id] ?? [];

            return [
                'zona'        => $z->nombre,
                'precio_base' => (float) $z->precio_base,
                'capacidad'   => array_sum($c),
                'vendidos'    => (int) ($c['vendidos'] ?? 0),
                'reservados'  => (int) ($c['reservados'] ?? 0),
                'disponibles' => (int) ($c['disponibles'] ?? 0),
                'recaudado'   => (float) ($recaudado[$z->id] ?? 0),
            ];
        })->values()->all();

        // ── Control de acceso ──
        $idsPagadas = $pagadas()->pluck('id');
        $accesos = $idsPagadas->isEmpty() ? collect() :
            DB::table('accesos')->whereIn('venta_id', $idsPagadas)->selectRaw('estatus, COUNT(*) n')->groupBy('estatus')->pluck('n', 'estatus');

        return [
            'evento'    => ['id' => $evento->id, 'titulo' => $evento->titulo, 'estatus' => $evento->estatus],
            'ingresos'  => ['brutos' => (float) $tot->brutos, 'comisiones' => (float) $tot->comisiones, 'neto' => (float) $tot->neto],
            'canales'   => ['online' => $canal(false), 'taquilla' => $canal(true)],
            'ocupacion' => ['total' => $capacidad] + $ocupacion,
            'accesos'   => ['validados' => (int) ($accesos['validado'] ?? 0), 'pendientes' => (int) ($accesos['pendiente'] ?? 0)],
            'por_zona'  => $porZona,
        ];
    }
}
