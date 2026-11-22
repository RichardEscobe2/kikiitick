<?php

namespace App\Http\Controllers;

use App\Exceptions\SolicitudOrganizadorException;
use App\Http\Requests\CotizarSolicitudRequest;
use App\Http\Resources\SolicitudResource;
use App\Models\SolicitudOrganizador;
use App\Services\SolicitudOrganizadorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lado del administrador en la contratación SaaS: cotizar, registrar contrato y pago, aprobar de forma
 * selectiva (materializando los recintos) o rechazar. Rutas bajo `/api/admin` (middleware `admin`, RN-02).
 */
class AdminSolicitudController extends Controller
{
    public function __construct(private readonly SolicitudOrganizadorService $solicitudes) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'estatus' => 'nullable|in:pendiente_cotizacion,cotizada,en_espera_pago,aprobada,rechazada',
            'tipo_solicitud' => 'nullable|in:alta_organizador,ampliacion_recintos',
        ]);

        $q = SolicitudOrganizador::with(['usuario:id,nombre,correo,rol,estatus_organizador', 'recintos', 'documentos'])->orderByDesc('id');
        foreach (['estatus', 'tipo_solicitud'] as $campo) {
            if (! empty($filtros[$campo])) {
                $q->where($campo, $filtros[$campo]);
            }
        }

        return response()->json($q->get()->map(fn (SolicitudOrganizador $s) => SolicitudResource::completa($s))->values());
    }

    /** `?plano=1` incluye la matriz de cada recinto (expediente del admin); por defecto no viaja. */
    public function show(Request $request, $id): JsonResponse
    {
        return response()->json(SolicitudResource::completa(SolicitudOrganizador::findOrFail($id), $request->boolean('plano')));
    }

    public function cotizar(CotizarSolicitudRequest $request, $id): JsonResponse
    {
        return $this->ejecutar($id, fn ($s) => $this->solicitudes->cotizar($s, $request->validated()), 'Cotización enviada al solicitante.');
    }

    public function contrato(Request $request, $id): JsonResponse
    {
        $d = $request->validate(['datos_bancarios_pago' => 'nullable|string|max:2000']);

        // El contrato es un PDF del expediente (POST …/documentos con tipo 'contrato'); aquí solo se registran los datos de pago.
        return $this->ejecutar($id, fn ($s) => $this->solicitudes->registrarContrato($s, $d['datos_bancarios_pago'] ?? null), 'Datos de pago registrados.');
    }

    public function aprobar(Request $request, $id): JsonResponse
    {
        return $this->ejecutar($id, fn ($s) => $this->solicitudes->aprobar($s), 'Solicitud aprobada: los recintos aceptados ya están disponibles para el organizador.');
    }

    /** RN-30 · dictamen de un recinto en la revisión del expediente (antes de cotizar). */
    public function dictaminarRecinto(Request $request, $id, $recinto): JsonResponse
    {
        $d = $request->validate(['decision' => 'required|in:aprobado,rechazado', 'motivo' => 'nullable|string|max:1000'], ['decision.required' => 'Indica si apruebas o rechazas el recinto.']);

        return $this->ejecutar($id, fn ($s) => $this->solicitudes->dictaminarRecinto($s, (int) $recinto, $d['decision'] === 'aprobado', $d['motivo'] ?? null, $request->user()), 'Dictamen del recinto guardado.');
    }

    /** El admin confirma que la transferencia llegó; sin esto no se puede aprobar. */
    public function confirmarPago(Request $request, $id): JsonResponse
    {
        return $this->ejecutar($id, fn ($s) => $this->solicitudes->confirmarPago($s, $request->user()), 'Pago confirmado. Ya puedes aprobar la solicitud.');
    }

    public function rechazar(Request $request, $id): JsonResponse
    {
        // El solicitante recibe este motivo tal cual: es obligatorio.
        $motivo = $request->validate(['motivo' => 'required|string|min:10|max:1000'], ['motivo.required' => 'Escribe el motivo del rechazo: se lo enviamos al solicitante.', 'motivo.min' => 'El motivo debe tener al menos 10 caracteres.'])['motivo'];

        return $this->ejecutar($id, fn ($s) => $this->solicitudes->rechazar($s, $motivo), 'Solicitud rechazada.');
    }

    private function ejecutar($id, callable $accion, string $mensaje): JsonResponse
    {
        $solicitud = SolicitudOrganizador::findOrFail($id);

        try {
            $solicitud = $accion($solicitud);
        } catch (SolicitudOrganizadorException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errores], $e->status);
        }

        return response()->json(['message' => $mensaje, 'solicitud' => SolicitudResource::completa($solicitud->load('documentos'))]);
    }
}
