<?php

namespace App\Http\Controllers;

use App\Http\Resources\EventoPublicoResource;
use App\Models\Evento;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Cartelera pública: eventos activos con los datos que necesitan el Home y la ficha del evento.
 *
 * Se usa el query builder con subconsultas correlacionadas (sin GROUP BY, que rompía bajo ONLY_FULL_GROUP_BY de
 * MySQL). El builder no aplica SoftDeletes, así que `deleted_at` se filtra a mano. Funciona igual en SQLite y MariaDB.
 */
class EventoPublicoController extends Controller
{
    /** GET /api/eventos — catálogo de eventos activos (no archivados) que aún no empiezan, ordenado por fecha. */
    public function index(): JsonResponse
    {
        return response()->json(EventoPublicoResource::collection($this->consulta()->orderBy('eventos.fecha_hora')->get())->resolve());
    }

    /** GET /api/eventos/{id} — ficha pública de un evento activo. */
    public function show(int $id): JsonResponse
    {
        $evento = $this->consulta()->where('eventos.id', $id)->first();

        if (! $evento) {
            return response()->json(['message' => 'Evento no encontrado.'], 404);
        }

        return response()->json((new EventoPublicoResource($evento))->resolve());
    }

    private function consulta(): Builder
    {
        return DB::table('eventos')
            ->join('teatros', 'eventos.teatro_id', '=', 'teatros.id')
            ->select(
                'eventos.id', 'eventos.titulo', 'eventos.subtitulo', 'eventos.descripcion', 'eventos.categoria', 'eventos.clasificacion',
                'eventos.imagen_url', 'eventos.fecha_hora', 'eventos.apertura_puertas_minutos', 'eventos.duracion_minutos',
                'eventos.max_boletos_por_orden', 'eventos.teatro_id',
                'teatros.nombre as teatro_nombre', 'teatros.ubicacion as teatro_ubicacion', 'teatros.ciudad as teatro_ciudad'
            )
            ->selectSub(fn ($q) => $q->from('zonas_evento')->selectRaw('MIN(precio_base)')->whereColumn('zonas_evento.evento_id', 'eventos.id'), 'precio_desde')
            ->selectSub(fn ($q) => $q->from('zonas_evento')->selectRaw('MAX(precio_base)')->whereColumn('zonas_evento.evento_id', 'eventos.id'), 'precio_hasta')
            ->selectSub(fn ($q) => $q->from('asientos_evento')->selectRaw('COUNT(*)')->whereColumn('asientos_evento.evento_id', 'eventos.id')->whereNotNull('asientos_evento.zona_evento_id'), 'butacas_totales')
            ->selectSub(fn ($q) => $q->from('asientos_evento')->selectRaw('COUNT(*)')->whereColumn('asientos_evento.evento_id', 'eventos.id')->whereNotNull('asientos_evento.zona_evento_id')
                ->where(fn ($w) => $w->where('asientos_evento.estado', 'disponible')
                    ->orWhere(fn ($r) => $r->where('asientos_evento.estado', 'reservado')->where('asientos_evento.reservado_hasta', '<', now()))), 'butacas_disponibles')
            ->where('eventos.estatus', 'activo')
            ->where('eventos.fecha_hora', '>', Evento::ahoraLocal())
            ->whereNull('eventos.deleted_at')
            ->whereNull('teatros.deleted_at');
    }
}
