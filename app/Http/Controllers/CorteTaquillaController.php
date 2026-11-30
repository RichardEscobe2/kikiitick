<?php

namespace App\Http\Controllers;

use App\Exceptions\CorteTaquillaException;
use App\Http\Requests\CerrarCorteRequest;
use App\Services\ArqueoTaquillaService;
use App\Support\Negocio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * RF-31 · Cortes de caja del ORGANIZADOR (S-03: el efectivo de taquilla es del recinto; la ruta excluye al admin).
 * RF-30 · «Mis ventas de hoy» del cajero: solo lectura y solo lo suyo.
 */
class CorteTaquillaController extends Controller
{
    public function __construct(private readonly ArqueoTaquillaService $arqueo) {}

    /** GET /api/pos/mis-ventas-hoy — jamás acepta usuario ni taquilla: la consulta se acota al autenticado. */
    public function misVentasHoy(Request $request): JsonResponse
    {
        return response()->json($this->arqueo->resumenDelDia($request->user(), Negocio::hoy()));
    }

    /** GET /api/organizador/cortes-taquilla?fecha=&taquilla_id= — consolidado del día + historial paginado. */
    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['fecha' => 'nullable|date_format:Y-m-d|before_or_equal:'.Negocio::hoy()->toDateString(), 'taquilla_id' => 'nullable|integer', 'desde' => 'nullable|date_format:Y-m-d', 'hasta' => 'nullable|date_format:Y-m-d', 'pagina' => 'nullable|integer|min:1']);
        $dia = isset($d['fecha']) ? Carbon::parse($d['fecha']) : Negocio::hoy();
        $historial = $this->arqueo->historial($request->user(), $d['desde'] ?? null, $d['hasta'] ?? null);

        return response()->json([
            'dia' => $this->arqueo->consolidado($request->user(), $dia, isset($d['taquilla_id']) ? (int) $d['taquilla_id'] : null),
            'historial' => ['data' => $historial->getCollection()->map(fn ($c) => $this->arqueo->corteArray($c))->values(), 'pagina' => $historial->currentPage(), 'paginas' => $historial->lastPage(), 'total' => $historial->total()],
        ]);
    }

    /** POST /api/organizador/cortes-taquilla — cierra un corte inmutable (no existe PUT ni DELETE). */
    public function store(CerrarCorteRequest $request): JsonResponse
    {
        try {
            $corte = $this->arqueo->cerrarCorte($request->user(), $request->validated());
        } catch (CorteTaquillaException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errores], $e->status);
        }

        return response()->json(['message' => 'Corte cerrado.', 'corte' => $this->arqueo->corteArray($corte)], 201);
    }
}
