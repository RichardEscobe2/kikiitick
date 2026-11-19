<?php

namespace App\Http\Controllers;

use App\Exceptions\LayoutInmutableException;
use App\Exceptions\LayoutInvalidoException;
use App\Models\Asiento;
use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use App\Services\LayoutGeneratorService;
use App\Services\LayoutRecintoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Plano físico versionado del recinto. No maneja zonas ni precios (eso es del evento).
 * Acceso: organizador aprobado dueño del recinto, o admin (el middleware 'organizador' ya filtra el rol).
 */
class LayoutRecintoController extends Controller
{
    public function __construct(
        private readonly LayoutRecintoService $layouts,
        private readonly LayoutGeneratorService $generador,
    ) {
    }

    public function index(Request $request, $teatroId): JsonResponse
    {
        [$teatro, $error] = $this->teatroAutorizado($request, $teatroId);
        if ($error) {
            return $error;
        }

        $lista = LayoutRecinto::where('teatro_id', $teatro->id)->orderBy('version')->get()->map(function (LayoutRecinto $l) use ($teatro) {
            return $this->resumen($l) + [
                'activo'        => $teatro->layout_activo_id === $l->id,
                'eventos_count' => Evento::where('layout_id', $l->id)->count(),
            ];
        });

        return response()->json(['layouts' => $lista]);
    }

    /** Nueva versión en borrador: generada desde parámetros o clonada de otra versión. */
    public function store(Request $request, $teatroId): JsonResponse
    {
        [$teatro, $error] = $this->teatroAutorizado($request, $teatroId);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'modo'              => 'required|in:generar,clonar',
            'layout_origen_id'  => 'required_if:modo,clonar|nullable|integer',
            'tipo_escenario'    => 'required_if:modo,generar|nullable|in:frontal,centro',
            'filas'             => 'required_if:modo,generar|nullable|integer|min:1|max:26',
            'asientos_por_fila' => 'required_if:modo,generar|nullable|integer|min:1|max:40',
            'pasillos_slots'    => 'nullable|array',
            'pasillos_slots.*'  => 'integer|min:1|max:40',
        ]);

        try {
            if ($data['modo'] === 'clonar') {
                $origen = LayoutRecinto::where('teatro_id', $teatro->id)->find($data['layout_origen_id']);
                if (! $origen) {
                    return response()->json(['message' => 'La versión de origen no existe en este recinto.'], 404);
                }
                $layout = $this->layouts->clonar($origen);
            } else {
                $layout = $this->layouts->crearBorradorGenerado(
                    $teatro, $data['tipo_escenario'], (int) $data['filas'], (int) $data['asientos_por_fila'], $data['pasillos_slots'] ?? []
                );
            }
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['layout' => [$e->getMessage()]]], 422);
        } catch (LayoutInvalidoException $e) {
            return $this->respuestaInvalida($e);
        }

        return response()->json(['message' => 'Nueva versión creada en borrador.', 'layout' => $this->resumen($layout)], 201);
    }

    /** Vista previa del generador (asistente de creación) sin persistir nada. */
    public function previsualizar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tipo_escenario'    => 'required|in:frontal,centro',
            'filas'             => 'required|integer|min:1|max:26',
            'asientos_por_fila' => 'required|integer|min:1|max:40',
            'pasillos_slots'    => 'nullable|array',
            'pasillos_slots.*'  => 'integer|min:1|max:40',
        ]);

        try {
            $g = $this->generador->generar($data['tipo_escenario'], (int) $data['filas'], (int) $data['asientos_por_fila'], $data['pasillos_slots'] ?? []);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['layout' => [$e->getMessage()]]], 422);
        }

        return response()->json($g);
    }

    /** Atajo de clonado: una nueva versión en borrador a partir de esta (sin tocar la publicada). */
    public function clonar(Request $request, $id): JsonResponse
    {
        [$layout, $error] = $this->layoutAutorizado($request, $id);
        if ($error) {
            return $error;
        }

        try {
            $nuevo = $this->layouts->clonar($layout);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['layout' => [$e->getMessage()]]], 422);
        } catch (LayoutInvalidoException $e) {
            return $this->respuestaInvalida($e);
        }

        return response()->json(['message' => 'Nueva versión creada en borrador.', 'layout' => $this->resumen($nuevo)], 201);
    }

    public function show(Request $request, $id): JsonResponse
    {
        [$layout, $error] = $this->layoutAutorizado($request, $id);
        if ($error) {
            return $error;
        }

        $celdas = Asiento::where('layout_id', $layout->id)->orderBy('fila_idx')->orderBy('col_idx')
            ->get(['id', 'fila', 'numero', 'codigo', 'fila_idx', 'col_idx', 'tipo'])
            ->map(fn ($a) => ['id' => $a->id, 'fila' => (int) $a->fila_idx, 'columna' => (int) $a->col_idx, 'tipo' => $a->tipo, 'codigo' => $a->tipo === 'asiento' ? $a->codigo : null]);

        return response()->json(['layout' => $this->resumen($layout), 'celdas' => $celdas]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        [$layout, $error] = $this->layoutAutorizado($request, $id);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'filas'            => 'required|integer|min:1',
            'columnas'         => 'required|integer|min:1',
            'tipo_escenario'   => 'required|in:frontal,centro',
            'celdas'           => 'required|array|min:1|max:1600',
            'celdas.*.fila'    => 'required|integer|min:0',
            'celdas.*.columna' => 'required|integer|min:0',
            'celdas.*.tipo'    => 'required|in:asiento,pasillo,escenario,vacio',
        ]);

        // Solo la geometría: cualquier otro campo (p. ej. zonas) se ignora a propósito.
        $celdas = array_map(fn ($c) => ['fila' => (int) $c['fila'], 'columna' => (int) $c['columna'], 'tipo' => $c['tipo']], $data['celdas']);

        try {
            $layout = $this->layouts->actualizar($layout, (int) $data['filas'], (int) $data['columnas'], $data['tipo_escenario'], $celdas);
        } catch (LayoutInmutableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (LayoutInvalidoException $e) {
            return $this->respuestaInvalida($e);
        }

        return response()->json(['message' => 'Layout guardado correctamente.', 'layout' => $this->resumen($layout)]);
    }

    public function publicar(Request $request, $id): JsonResponse
    {
        [$layout, $error] = $this->layoutAutorizado($request, $id);
        if ($error) {
            return $error;
        }

        try {
            $layout = $this->layouts->publicar($layout);
        } catch (LayoutInmutableException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (LayoutInvalidoException $e) {
            return $this->respuestaInvalida($e);
        }

        return response()->json(['message' => 'Layout publicado: ya es la versión activa del recinto.', 'layout' => $this->resumen($layout)]);
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    private function resumen(LayoutRecinto $l): array
    {
        $congelado = $this->layouts->estaCongelado($l);

        return [
            'id' => $l->id, 'teatro_id' => $l->teatro_id, 'version' => $l->version,
            'filas' => $l->filas, 'columnas' => $l->columnas, 'tipo_escenario' => $l->tipo_escenario,
            'estado' => $l->estado, 'publicado_at' => $l->publicado_at?->toIso8601String(),
            'congelado' => $congelado, 'editable' => $l->estado !== 'archivado' && ! $congelado,
        ];
    }

    private function respuestaInvalida(LayoutInvalidoException $e): JsonResponse
    {
        return response()->json(['message' => $e->getMessage(), 'errors' => ['celdas' => $e->errores]], 422);
    }

    /** @return array{0:?Teatro,1:?JsonResponse} */
    private function teatroAutorizado(Request $request, $teatroId): array
    {
        $teatro = Teatro::find($teatroId);
        if (! $teatro) {
            return [null, response()->json(['message' => 'Recinto no encontrado.'], 404)];
        }
        if ($request->user()->cannot('gestionarContenido', $teatro)) {
            return [null, response()->json(['message' => 'No tienes permiso sobre este recinto.'], 403)];
        }

        return [$teatro, null];
    }

    /** @return array{0:?LayoutRecinto,1:?JsonResponse} */
    private function layoutAutorizado(Request $request, $id): array
    {
        $layout = LayoutRecinto::find($id);
        if (! $layout) {
            return [null, response()->json(['message' => 'Layout no encontrado.'], 404)];
        }
        [, $error] = $this->teatroAutorizado($request, $layout->teatro_id);

        return $error ? [null, $error] : [$layout, null];
    }
}
