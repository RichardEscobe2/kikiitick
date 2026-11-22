<?php

namespace App\Http\Controllers;

use App\Exceptions\SolicitudOrganizadorException;
use App\Http\Requests\AceptarCotizacionRequest;
use App\Http\Requests\SolicitudOrganizadorRequest;
use App\Http\Resources\SolicitudResource;
use App\Models\SolicitudOrganizador;
use App\Services\SolicitudOrganizadorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lado del solicitante (cliente o organizador aprobado) en la contratación SaaS: enviar la solicitud,
 * consultarla, aceptar o declinar la cotización y avisar su pago. Las decisiones del admin viven en
 * AdminSolicitudController.
 */
class SolicitudOrganizadorController extends Controller
{
    public function __construct(private readonly SolicitudOrganizadorService $solicitudes) {}

    public function index(Request $request): JsonResponse
    {
        $lista = $request->user()->solicitudesOrganizador()->with(['recintos', 'documentos'])->get()
            ->map(fn (SolicitudOrganizador $s) => SolicitudResource::completa($s))->values();

        return response()->json($lista);
    }

    /** GET /solicitudes-organizador/vigente — la solicitud abierta del usuario (RN-25) o `data: null`. La regla la aplica el servidor; esto evita que el cliente adivine. */
    public function vigente(Request $request): JsonResponse
    {
        $s = $request->user()->solicitudAbierta()->first();

        return response()->json(['data' => $s ? ['id' => $s->id, 'estatus' => $s->estatus, 'tipo_solicitud' => $s->tipo_solicitud] : null]);
    }

    /** GET /solicitudes-organizador/datos-fiscales-vigentes — RN-26: lo que una ampliación hereda (con su origen) o `data: null`. */
    public function datosFiscalesVigentes(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->solicitudes->datosFiscalesVigentes($request->user())]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $s = $this->propia($request, $id);

        return $s ? response()->json(SolicitudResource::completa($s, conPlano: true)) : $this->noEncontrada();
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
            'message' => 'Solicitud enviada. Un administrador te enviará una cotización.',
            'solicitud' => SolicitudResource::completa($solicitud->load('documentos')),
            'usuario' => $request->user()->fresh(),
        ], 201);
    }

    public function aceptarCotizacion(Request $request, $id): JsonResponse
    {
        // Primero la propiedad (una solicitud ajena es 404), después la validación del cuerpo.
        if (! $this->propia($request, $id)) {
            return $this->noEncontrada();
        }
        $datos = app(AceptarCotizacionRequest::class);

        return $this->transicion($request, $id, fn ($s) => $this->solicitudes->aceptarCotizacion(
            $s, $request->user(), $datos->file('firma'), $datos->file('identificacion'), (string) $request->ip(),
        ), 'Cotización aceptada. Queda pendiente la validación de tu identificación y de tu pago.');
    }

    public function declinarCotizacion(Request $request, $id): JsonResponse
    {
        $motivo = $request->validate(['motivo' => 'nullable|string|max:1000'])['motivo'] ?? 'Cotización declinada por el solicitante.';

        return $this->transicion($request, $id, fn ($s) => $this->solicitudes->rechazar($s, $motivo, 'solicitante'), 'Solicitud declinada.');
    }

    /** El solicitante avisa que ya transfirió; el admin lo confirma antes de aprobar. */
    public function reportarPago(Request $request, $id): JsonResponse
    {
        $referencia = $request->validate(['referencia' => 'nullable|string|max:120'])['referencia'] ?? null;

        return $this->transicion($request, $id, fn ($s) => $this->solicitudes->reportarPago($s, $referencia), 'Aviso de pago registrado. Un administrador lo confirmará.');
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

        return response()->json(['message' => $mensaje, 'solicitud' => SolicitudResource::completa($s->load('documentos'))]);
    }

    private function propia(Request $request, $id): ?SolicitudOrganizador
    {
        $s = SolicitudOrganizador::find($id);

        // Una solicitud ajena se comporta como inexistente (404), incluso para un admin: este es el panel del solicitante.
        return $s && $s->usuario_id === $request->user()->id && $request->user()->can('view', $s) ? $s : null;
    }

    private function noEncontrada(): JsonResponse
    {
        return response()->json(['message' => 'Solicitud no encontrada.'], 404);
    }

    private function error(SolicitudOrganizadorException $e): JsonResponse
    {
        return response()->json(['message' => $e->getMessage(), 'errors' => $e->errores] + $e->extra, $e->status);
    }
}
