<?php

namespace App\Http\Controllers;

use App\Enums\TipoDocumento;
use App\Exceptions\SolicitudOrganizadorException;
use App\Http\Requests\RechazarDocumentoRequest;
use App\Http\Requests\SubirDocumentoRequest;
use App\Http\Resources\DocumentoResource;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Services\SolicitudDocumentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Archivos privados del expediente: se listan, se suben y se descargan solo con un enlace firmado de corta vida. */
class SolicitudDocumentoController extends Controller
{
    private const MINUTOS_ENLACE = 10;

    public function __construct(private readonly SolicitudDocumentoService $documentos) {}

    public function index(Request $request, $solicitudId): JsonResponse
    {
        $s = $this->visible($request, $solicitudId);

        return response()->json(DocumentoResource::collection($s->documentos()->orderBy('tipo')->get())->resolve());
    }

    /** Subida del solicitante (su propia solicitud abierta). */
    public function store(SubirDocumentoRequest $request, $solicitudId): JsonResponse
    {
        $s = SolicitudOrganizador::find($solicitudId);
        abort_unless($s && $s->usuario_id === $request->user()->id, 404, 'Solicitud no encontrada.');
        $this->authorize('subirDocumento', $s);

        return $this->guardar($request, $s);
    }

    /** Subida del administrador (por ejemplo, el contrato). */
    public function storeAdmin(SubirDocumentoRequest $request, $solicitudId): JsonResponse
    {
        return $this->guardar($request, SolicitudOrganizador::findOrFail($solicitudId));
    }

    public function verificar(Request $request, $documentoId): JsonResponse
    {
        $doc = $this->documentos->verificar(SolicitudDocumento::findOrFail($documentoId), $request->user());

        return response()->json(['message' => 'Documento verificado.', 'documento' => DocumentoResource::make($doc)->resolve()]);
    }

    /** A-01: el admin devuelve un documento con motivo obligatorio. */
    public function rechazar(RechazarDocumentoRequest $request, $documentoId): JsonResponse
    {
        try {
            $doc = $this->documentos->rechazar(SolicitudDocumento::findOrFail($documentoId), $request->user(), $request->validated('motivo'));
        } catch (SolicitudOrganizadorException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errores], $e->status);
        }

        return response()->json(['message' => 'Documento rechazado. El solicitante recibió el motivo.', 'documento' => DocumentoResource::make($doc)->resolve()]);
    }

    /** Emite el enlace firmado (10 min) de un documento que el usuario puede ver. */
    public function enlace(Request $request, $solicitudId, $documentoId): JsonResponse
    {
        $s = $this->visible($request, $solicitudId);
        $doc = $s->documentos()->whereKey($documentoId)->firstOrFail();

        $expira = now()->addMinutes(self::MINUTOS_ENLACE);

        return response()->json([
            'url' => URL::temporarySignedRoute('solicitud-documentos.descargar', $expira, ['documento' => $doc->id]),
            'expira_en' => $expira->toIso8601String(),
        ]);
    }

    /** Ruta pública protegida solo por la firma del enlace (middleware `signed`). */
    public function descargar($documentoId): StreamedResponse
    {
        $doc = SolicitudDocumento::findOrFail($documentoId);
        abort_unless(Storage::disk($doc->disco)->exists($doc->ruta), 404, 'El archivo ya no está disponible.');

        return Storage::disk($doc->disco)->download($doc->ruta, $doc->nombre_original);
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    private function guardar(SubirDocumentoRequest $request, SolicitudOrganizador $s): JsonResponse
    {
        try {
            $doc = $this->documentos->guardar($s, TipoDocumento::from($request->validated('tipo')), $request->file('archivo'), $request->user());
        } catch (SolicitudOrganizadorException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errores], $e->status);
        }

        return response()->json(['message' => 'Documento guardado.', 'documento' => DocumentoResource::make($doc)->resolve()], 201);
    }

    /** Solicitud que el usuario puede ver: la suya o cualquiera si es admin; una ajena se comporta como inexistente. */
    private function visible(Request $request, $solicitudId): SolicitudOrganizador
    {
        $s = SolicitudOrganizador::find($solicitudId);
        abort_unless($s && $request->user()->can('view', $s), 404, 'Solicitud no encontrada.');

        return $s;
    }
}
