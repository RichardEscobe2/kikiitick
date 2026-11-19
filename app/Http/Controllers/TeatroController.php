<?php

namespace App\Http\Controllers;

use App\Exceptions\LayoutInvalidoException;
use App\Models\Asiento;
use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use App\Services\LayoutRecintoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Recintos (datos generales y ciclo de vida). La estructura física se gestiona en los layouts
 * versionados (LayoutRecintoController) y las zonas/tarifas en cada evento (EventoComercialController).
 */
class TeatroController extends Controller
{
    private function verificarEstatusOrganizador($user)
    {
        if ($user->rol !== 'admin' && $user->estatus_organizador !== 'aprobado') {
            return response()->json([
                'message' => 'Tu cuenta de organizador no ha sido aprobada por un administrador.'
            ], 403);
        }
        return null;
    }

    /** Un admin siempre tiene acceso; cualquier otro usuario debe ser el propietario del recurso. */
    private function esPropietarioOAdmin($user, int $ownerId): bool
    {
        return $user->rol === 'admin' || $user->id === $ownerId;
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $query = Teatro::query();

        if ($user->rol !== 'admin') {
            $query->where('usuario_id', $user->id);
        }

        $teatros = $query->orderBy('id', 'DESC')->get();

        // Payload LIGERO para listados: el plano completo se pide aparte (GET /layouts/{id}).
        $layouts = LayoutRecinto::whereIn('id', $teatros->pluck('layout_activo_id')->filter())->get()->keyBy('id');
        $butacas = Asiento::whereIn('layout_id', $layouts->keys())->where('tipo', 'asiento')
            ->selectRaw('layout_id, COUNT(*) total')->groupBy('layout_id')->pluck('total', 'layout_id');
        $eventos = Evento::whereIn('teatro_id', $teatros->pluck('id'))
            ->selectRaw('teatro_id, COUNT(*) total')->groupBy('teatro_id')->pluck('total', 'teatro_id');

        return response()->json($teatros->map(function (Teatro $t) use ($layouts, $butacas, $eventos) {
            $l = $t->layout_activo_id ? $layouts->get($t->layout_activo_id) : null;

            return $t->only(['id', 'usuario_id', 'nombre', 'ubicacion', 'capacidad_total', 'layout_activo_id']) + [
                'layout_activo' => $l ? [
                    'id' => $l->id, 'version' => $l->version, 'filas' => $l->filas, 'columnas' => $l->columnas,
                    'tipo_escenario' => $l->tipo_escenario, 'estado' => $l->estado,
                ] : null,
                'butacas'       => (int) ($butacas[$t->layout_activo_id] ?? 0),
                'eventos_count' => (int) ($eventos[$t->id] ?? 0),
            ];
        })->values(), 200);
    }

    /**
     * Crea el recinto junto con su primer plano. Los campos filas_totales / asientos_por_fila /
     * pasillos_slots / posicion_escenario son los DATOS DEL ASISTENTE de generación: no se guardan en el
     * recinto, solo producen el layout inicial (escenario, pasillos y asientos ya materializados).
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Modelo SaaS: un organizador NO crea recintos por su cuenta; los recibe al aprobarse una solicitud
        // (alta o ampliación). Solo un admin puede dar de alta un recinto directamente.
        if ($user->rol !== 'admin') {
            return response()->json([
                'message' => 'Los organizadores no pueden crear recintos directamente. Envía una solicitud de ampliación de recintos.'
            ], 403);
        }

        $validated = $request->validate([
            'nombre'             => ['required', 'string', 'max:255', 'regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/'],
            'ubicacion'          => 'required|string|max:255',
            'capacidad_total'    => 'required|integer|min:1',
            'filas_totales'      => 'required|integer|min:1|max:26', // A - Z
            'asientos_por_fila'  => 'required|integer|min:1|max:40',
            'pasillos_slots'     => 'nullable|array',
            'pasillos_slots.*'   => 'integer|min:1|max:40',
            'posicion_escenario' => 'required|in:arriba,centro',
        ], [
            'nombre.regex' => 'El nombre del recinto solo puede contener letras y espacios (sin números).'
        ]);

        // Validación de aforo máximo
        $sillasTotalesMatriz = $validated['filas_totales'] * $validated['asientos_por_fila'];
        if ($sillasTotalesMatriz > $validated['capacidad_total']) {
            return response()->json([
                'message' => "El total de asientos calculados en la matriz ({$sillasTotalesMatriz} sillas) sobrepasa la capacidad total del aforo ({$validated['capacidad_total']}). Reduzca las filas o asientos por fila."
            ], 422);
        }

        try {
            // El recinto y su primer plano se crean juntos: si el plano no es válido no queda un recinto a medias.
            $teatro = DB::transaction(function () use ($user, $validated) {
                $teatro = Teatro::create([
                    'usuario_id'      => $user->id,
                    'nombre'          => trim($validated['nombre']),
                    'ubicacion'       => trim($validated['ubicacion']),
                    'capacidad_total' => $validated['capacidad_total'],
                ]);
                app(LayoutRecintoService::class)->crearInicial($teatro, [
                    'tipo'              => $validated['posicion_escenario'] === 'centro' ? 'centro' : 'frontal',
                    'filas'             => $validated['filas_totales'],
                    'asientos_por_fila' => $validated['asientos_por_fila'],
                    'pasillos'          => $validated['pasillos_slots'] ?? [],
                ]);

                return $teatro->fresh();
            });
        } catch (InvalidArgumentException | LayoutInvalidoException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['layout' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'message' => 'Recinto y plano creados correctamente.',
            'teatro'  => $teatro
        ], 201);
    }

    /** Datos generales del recinto. El plano (estructura física) se edita en sus layouts. */
    public function update(Request $request, $id)
    {
        $user = $request->user();
        if ($error = $this->verificarEstatusOrganizador($user)) return $error;

        $teatro = Teatro::find($id);

        if (!$teatro) {
            return response()->json(['message' => 'Recinto no encontrado.'], 404);
        }

        if (!$this->esPropietarioOAdmin($user, $teatro->usuario_id)) {
            return response()->json(['message' => 'No tienes permiso para editar este recinto.'], 403);
        }

        $validated = $request->validate([
            'nombre'          => ['required', 'string', 'max:255', 'regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/'],
            'ubicacion'       => 'required|string|max:255',
            'capacidad_total' => 'nullable|integer|min:1',
        ], [
            'nombre.regex' => 'El nombre del recinto solo puede contener letras y espacios (sin números).'
        ]);

        $capacidad = $validated['capacidad_total'] ?? $teatro->capacidad_total;

        // El aforo no puede quedar por debajo de las butacas del plano activo.
        $butacas = $teatro->layout_activo_id
            ? Asiento::where('layout_id', $teatro->layout_activo_id)->where('tipo', 'asiento')->count()
            : 0;
        if ($butacas > $capacidad) {
            return response()->json([
                'message' => "No se puede guardar: el plano activo tiene {$butacas} butacas y supera el aforo indicado ({$capacidad}). Reduce el plano o aumenta el aforo."
            ], 422);
        }

        $teatro->update([
            'nombre'          => trim($validated['nombre']),
            'ubicacion'       => trim($validated['ubicacion']),
            'capacidad_total' => $capacidad,
        ]);

        return response()->json([
            'message' => 'Recinto actualizado exitosamente.',
            'teatro'  => $teatro->fresh()
        ], 200);
    }

    /** Archiva el recinto (soft delete): conserva su plano y su histórico. Bloqueado si tiene eventos. */
    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        $teatro = Teatro::find($id);

        if (!$teatro) {
            return response()->json(['message' => 'Recinto no encontrado.'], 404);
        }

        if (!$this->esPropietarioOAdmin($user, $teatro->usuario_id)) {
            return response()->json(['message' => 'No tienes permiso para eliminar este recinto.'], 403);
        }

        if (Evento::where('teatro_id', $id)->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar el recinto porque tiene eventos vinculados.'
            ], 409);
        }

        $teatro->delete();

        return response()->json(['message' => 'Recinto eliminado correctamente.'], 200);
    }
}
