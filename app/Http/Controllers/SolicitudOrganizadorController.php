<?php

namespace App\Http\Controllers;

use App\Exceptions\SolicitudOrganizadorException;
use App\Http\Requests\SolicitudOrganizadorRequest;
use App\Models\SolicitudOrganizador;
use App\Services\SolicitudOrganizadorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lado del solicitante (cliente o organizador aprobado) en la contratación SaaS: enviar la solicitud,
 * consultarla y aceptar o declinar la cotización. Las decisiones del admin viven en AdminSolicitudController.
 */
class SolicitudOrganizadorController extends Controller
{
    /** Rutas de archivo internas: el solicitante no necesita verlas. */
    private const OCULTOS = [];

    public function __construct(private readonly SolicitudOrganizadorService $solicitudes)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $lista = $request->user()->solicitudesOrganizador()->with('recintos')->get()
            ->each(fn (SolicitudOrganizador $s) => $this->ocultar($s, false));

        return response()->json($lista);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $s = $this->propia($request, $id);

        return $s ? response()->json($this->ocultar($s->load('recintos'), true)) : $this->noEncontrada();
    }

    public function store(SolicitudOrganizadorRequest $request): JsonResponse
    {
        try {
            $solicitud = $this->solicitudes->crear(
                $request->user(),
                $request->validated(),
                array_filter($request->only(['constancia_fiscal', 'identificacion_oficial'])),
            );
        } catch (SolicitudOrganizadorException $e) {
            return $this->error($e);
        }

        return response()->json([
            'message'   => 'Solicitud enviada. Un administrador te enviará una cotización.',
            'solicitud' => $this->ocultar($solicitud, false),
            'usuario'   => $request->user()->fresh(),
        ], 201);
    }

    public function aceptarCotizacion(Request $request, $id): JsonResponse
    {
        return $this->transicion($request, $id, fn ($s) => $this->solicitudes->aceptarCotizacion($s), 'Cotización aceptada. Queda pendiente la firma del contrato y la validación del pago.');
    }

    public function declinarCotizacion(Request $request, $id): JsonResponse
    {
        $motivo = $request->validate(['motivo' => 'nullable|string|max:1000'])['motivo'] ?? 'Cotización declinada por el solicitante.';

        return $this->transicion($request, $id, fn ($s) => $this->solicitudes->rechazar($s, $motivo), 'Solicitud declinada.');
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    private function transicion(Request $request, $id, callable $accion, string $mensaje): JsonResponse
    {
        $s = $this->propia($request, $id);
        if (! $s) {
            return $this->noEncontrada();
        }

        try {
            $s = $accion($s);
        } catch (SolicitudOrganizadorException $e) {
            return $this->error($e);
        }

        return response()->json(['message' => $mensaje, 'solicitud' => $this->ocultar($s, false)]);
    }

    private function propia(Request $request, $id): ?SolicitudOrganizador
    {
        $s = SolicitudOrganizador::find($id);

        // Una solicitud ajena se comporta como inexistente (404).
        return $s && $request->user()->can('view', $s) && $s->usuario_id === $request->user()->id ? $s : null;
    }

    private function ocultar(SolicitudOrganizador $s, bool $conPlano): SolicitudOrganizador
    {
        $s->makeHidden(self::OCULTOS);
        $s->recintos?->each(fn ($r) => $conPlano ? $r : $r->makeHidden('layout_json'));

        return $s;
    }

    private function noEncontrada(): JsonResponse
    {
        return response()->json(['message' => 'Solicitud no encontrada.'], 404);
    }

    private function error(SolicitudOrganizadorException $e): JsonResponse
    {
        return response()->json(['message' => $e->getMessage(), 'errors' => $e->errores], $e->status);
    }
}
