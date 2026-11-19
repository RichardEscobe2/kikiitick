<?php

namespace App\Http\Controllers;

use App\Exceptions\ConfiguracionComercialException;
use App\Models\Evento;
use App\Models\Teatro;
use App\Models\ZonaEvento;
use App\Services\EventoComercialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configuración comercial de UN evento: zonas, tarifas, asignación sobre las butacas del
 * plano que el evento hereda, y publicación. Acceso: organizador dueño del recinto, o admin.
 */
class EventoComercialController extends Controller
{
    public function __construct(private readonly EventoComercialService $comercial)
    {
    }

    public function configuracion(Request $request, $id): JsonResponse
    {
        $evento = $this->evento($request, $id);

        return $evento
            ? response()->json($this->comercial->configuracion($evento))
            : $this->noEncontrado();
    }

    /** GET /api/organizador/eventos/{id}/checklist — requisitos de publicación con su estado. */
    public function checklist(Request $request, $id): JsonResponse
    {
        $evento = $this->evento($request, $id);

        return $evento ? response()->json($this->comercial->checklist($evento)) : $this->noEncontrado();
    }

    public function crearZona(Request $request, $id): JsonResponse
    {
        $evento = $this->evento($request, $id);
        if (! $evento) {
            return $this->noEncontrado();
        }

        $data = $request->validate([
            'nombre'           => 'required|string|max:100',
            'nivel_proximidad' => 'nullable|in:0x,1x,2x,3x,4x',
            'color'            => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'precio_base'      => 'required|numeric|gt:0|max:9999999',
            'comision_unitaria' => 'nullable|numeric|min:0|max:99999',
        ], [
            'precio_base.gt' => 'La tarifa de la zona debe ser mayor a 0.',
        ]);

        return $this->conExcepciones(fn () => response()->json([
            'message' => 'Zona creada.',
            'zona'    => $this->zona($this->comercial->crearZona($evento, $data)),
        ], 201));
    }

    public function actualizarZona(Request $request, $zonaId): JsonResponse
    {
        $zona = $this->zonaAutorizada($request, $zonaId);
        if (! $zona) {
            return $this->noEncontrado('Zona no encontrada.');
        }

        $data = $request->validate([
            'nombre'           => 'sometimes|required|string|max:100',
            'nivel_proximidad' => 'sometimes|in:0x,1x,2x,3x,4x',
            'color'            => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'precio_base'      => 'sometimes|required|numeric|gt:0|max:9999999',
            'comision_unitaria' => 'sometimes|nullable|numeric|min:0|max:99999',
        ], [
            'precio_base.gt' => 'La tarifa de la zona debe ser mayor a 0.',
        ]);

        return $this->conExcepciones(fn () => response()->json([
            'message' => 'Zona actualizada.',
            'zona'    => $this->zona($this->comercial->actualizarZona($zona, $data)),
        ]));
    }

    public function eliminarZona(Request $request, $zonaId): JsonResponse
    {
        $zona = $this->zonaAutorizada($request, $zonaId);
        if (! $zona) {
            return $this->noEncontrado('Zona no encontrada.');
        }

        return $this->conExcepciones(function () use ($zona) {
            $this->comercial->eliminarZona($zona);

            return response()->json(['message' => 'Zona eliminada; sus butacas quedaron sin zona.']);
        });
    }

    public function asignar(Request $request, $id): JsonResponse
    {
        $evento = $this->evento($request, $id);
        if (! $evento) {
            return $this->noEncontrado();
        }

        $data = $request->validate([
            'asignaciones'                  => 'required|array|min:1|max:50',
            'asignaciones.*.zona_evento_id' => 'present|nullable|integer',
            'asignaciones.*.asiento_ids'    => 'nullable|array|max:2000',
            'asignaciones.*.asiento_ids.*'  => 'integer',
            'asignaciones.*.filas'          => 'nullable|array|max:26',
            'asignaciones.*.filas.*'        => 'string|max:3',
        ]);

        return $this->conExcepciones(fn () => response()->json([
            'message'             => 'Zonas asignadas.',
            'asientos_actualizados' => $this->comercial->asignar($evento, $data['asignaciones']),
        ]));
    }

    public function publicar(Request $request, $id): JsonResponse
    {
        $evento = $this->evento($request, $id);
        if (! $evento) {
            return $this->noEncontrado();
        }

        return $this->conExcepciones(fn () => response()->json([
            'message' => 'Evento publicado: ya está a la venta.',
            'evento'  => $this->comercial->publicar($evento),
        ]));
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    private function evento(Request $request, $id): ?Evento
    {
        $evento = Evento::find($id);

        return $evento && $request->user()->can('view', $evento) ? $evento : null;
    }

    private function zonaAutorizada(Request $request, $zonaId): ?ZonaEvento
    {
        $zona = ZonaEvento::find($zonaId);

        return ($zona && $this->evento($request, $zona->evento_id)) ? $zona : null;
    }

    private function zona(ZonaEvento $z): array
    {
        return [
            'id' => $z->id, 'evento_id' => $z->evento_id, 'nombre' => $z->nombre, 'nivel_proximidad' => $z->nivel_proximidad,
            'color' => $z->color, 'precio_base' => (float) $z->precio_base, 'comision_unitaria' => (float) $z->comision_unitaria, 'orden' => $z->orden,
        ];
    }

    private function noEncontrado(string $msg = 'Evento no encontrado o no autorizado.'): JsonResponse
    {
        return response()->json(['message' => $msg], 404);
    }

    private function conExcepciones(callable $accion): JsonResponse
    {
        try {
            return $accion();
        } catch (ConfiguracionComercialException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors'  => ['publicacion' => $e->errores ?: [$e->getMessage()]],
                'detalle' => $e->detalle,
            ], $e->status);
        }
    }
}
