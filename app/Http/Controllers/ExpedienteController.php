<?php

namespace App\Http\Controllers;

use App\Enums\TipoDocumento;
use App\Exceptions\SolicitudOrganizadorException;
use App\Models\CambioExpediente;
use App\Models\SolicitudOrganizador;
use App\Rules\ArchivoDocumentoReal;
use App\Rules\CorreoConDominio;
use App\Services\ExpedienteService;
use App\Services\OtpService;
use App\Services\SolicitudDocumentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/** Expediente vigente del organizador (consulta y solicitud de cambios) y revisión de esos cambios por el admin. */
class ExpedienteController extends Controller
{
    public function __construct(private readonly ExpedienteService $expedientes, private readonly OtpService $otp) {}

    public function show(Request $request): JsonResponse
    {
        $s = $this->expedientes->expedienteDe($request->user());
        if (! $s) {
            return response()->json(['data' => null]);
        }
        // Documentos vigentes de todas sus solicitudes aprobadas (incluye contratos de ampliaciones).
        $solicitudes = SolicitudOrganizador::where('usuario_id', $request->user()->id)->where('estatus', SolicitudOrganizador::APROBADA)->with('documentos')->orderBy('id')->get();

        return response()->json(['data' => [
            'solicitud_id' => $s->id,
            'fiscales' => $s->only(ExpedienteService::CAMPOS_FISCALES),
            'documentos' => $solicitudes->flatMap(fn ($sol) => $sol->documentos->map(fn ($d) => [
                'id' => $d->id, 'solicitud_id' => $sol->id, 'tipo' => $d->tipo, 'etiqueta' => ucfirst(SolicitudDocumentoService::ETIQUETAS[$d->tipo] ?? $d->tipo),
                'nombre' => $d->nombre_original, 'estatus' => $d->estatus,
                'reemplazable' => $sol->id === $s->id && in_array($d->tipo, $this->reemplazables(), true),
            ]))->values(),
            'cambios' => CambioExpediente::where('usuario_id', $request->user()->id)->orderByDesc('id')->limit(10)->get()->map(fn ($c) => $this->resumen($c)),
        ]]);
    }

    public function documento(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', 'string', Rule::in($this->reemplazables())],
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.ArchivoDocumentoReal::MAX_KB, new ArchivoDocumentoReal],
            'codigo' => ['nullable', 'string', 'size:6'],
        ], ['archivo.max' => ArchivoDocumentoReal::AVISO_TAMANO, 'archivo.uploaded' => ArchivoDocumentoReal::AVISO_NO_RECIBIDO]);

        return $this->pedir($request, $datos['codigo'] ?? null, fn ($u, $s) => $this->expedientes->pedirDocumento($u, $s, TipoDocumento::from($datos['tipo']), $request->file('archivo')));
    }

    public function fiscales(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'razon_social' => ['required', 'string', 'max:255'],
            'rfc' => ['required', 'string', 'max:13', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/'],
            'regimen_fiscal' => ['nullable', 'string', 'max:120'],
            'domicilio_fiscal' => ['nullable', 'string', 'max:500'],
            'codigo_postal_fiscal' => ['nullable', 'digits:5'],
            'representante_legal' => ['nullable', 'string', 'max:255'],
            'correo_facturacion' => ['nullable', 'string', 'max:255', new CorreoConDominio],
            'codigo' => ['nullable', 'string', 'size:6'],
        ]);

        return $this->pedir($request, $datos['codigo'] ?? null, fn ($u, $s) => $this->expedientes->pedirDatosFiscales($u, $s, $datos));
    }

    // ───────── Admin ─────────

    public function pendientes(): JsonResponse
    {
        return response()->json(CambioExpediente::where('estatus', 'en_revision')->with(['usuario:id,nombre,correo', 'solicitud'])->orderBy('id')->get()->map(fn ($c) => $this->resumen($c) + [
            'usuario' => $c->usuario?->only(['nombre', 'correo']),
            'propuesto' => $c->tipo === 'fiscales' ? $c->datos : ['nombre' => $c->datos['nombre_original']],
            'vigente' => $c->tipo === 'fiscales' ? $c->solicitud->only(array_keys($c->datos)) : null,
            'enlace' => $c->tipo === 'documento' ? URL::temporarySignedRoute('cambios-expediente.descargar', now()->addMinutes(10), ['cambio' => $c->id]) : null,
        ]));
    }

    public function resolver(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['decision' => ['required', Rule::in(['aprobado', 'rechazado'])], 'motivo' => ['required_if:decision,rechazado', 'nullable', 'string', 'min:10', 'max:1000']]);
        try {
            $c = $this->expedientes->resolver(CambioExpediente::findOrFail($id), $request->user(), $d['decision'] === 'aprobado', $d['motivo'] ?? null);
        } catch (SolicitudOrganizadorException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json(['message' => 'Revisión guardada.', 'cambio' => $this->resumen($c)]);
    }

    /** Ruta protegida solo por la firma temporal del enlace. */
    public function descargar(int $cambio)
    {
        $c = CambioExpediente::where('tipo', 'documento')->findOrFail($cambio);
        abort_unless(Storage::disk('local')->exists($c->datos['ruta']), 404, 'El archivo ya no está disponible.');

        return Storage::disk('local')->download($c->datos['ruta'], $c->datos['nombre_original']);
    }

    private function pedir(Request $request, ?string $codigo, callable $accion): JsonResponse
    {
        $s = $this->expedientes->expedienteDe($request->user());
        abort_unless($s !== null, 404, 'No tienes un expediente aprobado.');
        $this->otp->exigir($request->user(), 'expediente', $codigo);

        try {
            $c = $accion($request->user(), $s);
        } catch (SolicitudOrganizadorException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json(['message' => 'Enviado. Tu cambio está en revisión.', 'cambio' => $this->resumen($c)], 201);
    }

    /** @return list<string> */
    private function reemplazables(): array
    {
        return array_map(fn (TipoDocumento $t) => $t->value, [TipoDocumento::ConstanciaFiscal, TipoDocumento::IdentificacionOficial, TipoDocumento::ActaConstitutiva]);
    }

    /** @return array<string,mixed> */
    private function resumen(CambioExpediente $c): array
    {
        return [
            'id' => $c->id, 'tipo' => $c->tipo, 'documento_tipo' => $c->documento_tipo,
            'etiqueta' => $c->tipo === 'fiscales' ? 'Datos fiscales' : ucfirst(SolicitudDocumentoService::ETIQUETAS[$c->documento_tipo] ?? (string) $c->documento_tipo),
            'estatus' => $c->estatus, 'motivo_rechazo' => $c->motivo_rechazo, 'creado' => $c->created_at?->toIso8601String(),
        ];
    }
}
