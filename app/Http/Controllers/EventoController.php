<?php

namespace App\Http\Controllers;

use App\Exceptions\ConfiguracionComercialException;
use App\Http\Requests\GuardarEventoRequest;
use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use App\Models\ZonaEvento;
use App\Services\CancelacionEventoService;
use App\Services\CompraService;
use App\Services\EventoComercialService;
use App\Services\ImagenEventoService;
use App\Services\SuscripcionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EventoController extends Controller
{
    /**
     * Obtener los eventos creados en los recintos del organizador autenticado
     */
    public function index(Request $request)
    {
        $usuario = $request->user();

        $query = Evento::with('teatro');

        if ($usuario->rol !== 'admin') {
            $query->whereIn('teatro_id', Teatro::where('usuario_id', $usuario->id)->select('id'));
        }

        $eventos = $query->orderBy('fecha_hora', 'asc')->get();

        // Resumen comercial para las tarjetas del organizador (sin cargar el plano completo).
        $ids = $eventos->pluck('id');
        $zonas = ZonaEvento::whereIn('evento_id', $ids)->selectRaw('evento_id, COUNT(*) total')->groupBy('evento_id')->pluck('total', 'evento_id');
        $butacas = AsientoEvento::whereIn('evento_id', $ids)
            ->selectRaw('evento_id, COUNT(*) total, SUM(CASE WHEN zona_evento_id IS NULL THEN 1 ELSE 0 END) sin_zona, SUM(CASE WHEN estado IN (\'reservado\', \'vendido\') THEN 1 ELSE 0 END) comprometidas')
            ->groupBy('evento_id')->get()->keyBy('evento_id');
        $layouts = LayoutRecinto::whereIn('id', $eventos->pluck('layout_id')->filter())->pluck('version', 'id');

        $eventos->each(function (Evento $e) use ($zonas, $butacas, $layouts) {
            $e->setAttribute('resumen', [
                'zonas' => (int) ($zonas[$e->id] ?? 0),
                'butacas' => (int) ($butacas[$e->id]->total ?? 0),
                'butacas_sin_zona' => (int) ($butacas[$e->id]->sin_zona ?? 0),
                // RN-14: con butacas reservadas o vendidas el evento no se puede eliminar.
                'butacas_comprometidas' => (int) ($butacas[$e->id]->comprometidas ?? 0),
                'layout_version' => $e->layout_id ? ($layouts[$e->layout_id] ?? null) : null,
            ]);
        });

        return response()->json($eventos, 200);
    }

    /**
     * Busca un evento autorizando por propiedad del recinto, con bypass para administradores.
     */
    private function buscarEventoAutorizado($usuario, $id)
    {
        $evento = Evento::find($id);

        // Un evento ajeno se comporta como inexistente (404), no como "prohibido": no revela que existe.
        return $evento && $usuario->can('view', $evento) ? $evento : null;
    }

    public function store(GuardarEventoRequest $request)
    {
        $usuario = $request->user();

        $validated = $request->validated();

        // 🛡️ RN-02 / RN-17: solo el dueño aprobado del recinto (o un admin) crea eventos en él (TeatroPolicy).
        $teatro = Teatro::findOrFail($validated['teatro_id']);
        $this->authorize('gestionarContenido', $teatro);

        // 💰 La comisión por boleto es la pactada en la suscripción del dueño del recinto, congelada en el evento
        // (snapshot). Nadie la teclea: un organizador no puede fijar su propia comisión.
        $suscripcion = app(SuscripcionService::class)->vigenteParaRecinto($teatro);
        if (! $suscripcion) {
            return response()->json(['message' => 'No hay una suscripción anual vigente para este recinto. Renueva tu suscripción para publicar eventos.'], 422);
        }

        // 🧱 El evento hereda el plano ACTIVO y publicado del recinto y lo fija: editar el recinto
        // después ya no puede alterar este evento (se crea una versión nueva del plano).
        $layoutId = $teatro->layout_activo_id;
        $layout = $layoutId ? LayoutRecinto::find($layoutId) : null;
        if (! $layout || $layout->estado !== 'publicado') {
            return response()->json(['message' => 'El recinto no tiene un plano publicado. Publica el layout del recinto antes de crear eventos.'], 422);
        }

        // La columna es obligatoria: un evento sin imagen usa la ilustración por defecto en vez de fallar con 500.
        $urlFinalImagen = ($request->hasFile('imagen') ? app(ImagenEventoService::class)->guardar($request->file('imagen')) : ($validated['imagen_url'] ?? null)) ?: '/images/evento-placeholder.svg';

        $evento = Evento::create([
            'teatro_id' => $validated['teatro_id'],
            'layout_id' => $layout->id,
            'titulo' => $validated['titulo'],
            'subtitulo' => $validated['subtitulo'] ?? null,
            'descripcion' => $validated['descripcion'] ?? null,
            'imagen_url' => $urlFinalImagen,
            'categoria' => $validated['categoria'],
            'fecha_hora' => $validated['fecha_hora'],
            'apertura_puertas_minutos' => $validated['apertura_puertas_minutos'] ?? null,
            'duracion_minutos' => $validated['duracion_minutos'] ?? null,
            'clasificacion' => $validated['clasificacion'] ?? null,
            'max_boletos_por_orden' => $validated['max_boletos_por_orden'] ?? CompraService::MAX_BOLETOS_POR_ORDEN,
            'comision_por_boleto' => $suscripcion->comision_por_boleto,
            // RN-21: el porcentaje pactado en la suscripción se congela en el evento.
            'comision_porcentaje' => $suscripcion->comision_porcentaje,
            // Un evento nace SIEMPRE en borrador: solo se activa al publicarlo (zonas y tarifas completas).
            'estatus' => 'borrador',
        ]);

        app(EventoComercialService::class)->inicializarInventario($evento);

        return response()->json([
            'message' => 'Evento creado exitosamente.',
            'evento' => $evento->load('teatro'),
        ], 201);
    }

    /**
     * Actualizar datos de un evento
     */
    public function update(GuardarEventoRequest $request, $id)
    {
        $usuario = $request->user();

        $evento = $this->buscarEventoAutorizado($usuario, $id);

        if (! $evento) {
            return response()->json(['message' => 'Evento no encontrado o no autorizado.'], 404);
        }

        $validated = $request->validated();

        $imagenes = app(ImagenEventoService::class);
        $anterior = $evento->imagen_url;
        if ($request->hasFile('imagen')) {
            $validated['imagen_url'] = $imagenes->guardar($request->file('imagen'));
        }
        if (isset($validated['imagen_url']) && $validated['imagen_url'] !== $anterior) {
            $imagenes->borrarSiEsPropia($anterior);   // al reemplazar no quedan huérfanos en storage
        }
        if (empty($validated['imagen_url'])) {
            unset($validated['imagen_url']);          // sin dato nuevo se conserva la actual (la columna no admite NULL)
        }

        unset($validated['imagen']);
        if (array_key_exists('max_boletos_por_orden', $validated) && $validated['max_boletos_por_orden'] === null) {
            unset($validated['max_boletos_por_orden']); // la columna no admite NULL: omitirlo conserva el valor actual
        }

        try {
            if ($evento->layout_id && (int) $validated['teatro_id'] !== (int) $evento->teatro_id) {
                throw new ConfiguracionComercialException('No se puede cambiar el recinto de un evento que ya tiene un plano asignado.', 422);
            }
            $this->exigirNoCancelado($evento);
            // Las reglas se aplican sobre los datos NUEVOS: reactivar con otra fecha es válido; publicar en el pasado, no.
            $propuesto = (clone $evento)->fill(['fecha_hora' => $validated['fecha_hora']]);
            if ($validated['estatus'] !== $evento->estatus) {
                $this->aplicarReglasDeEstatus($propuesto, $validated['estatus']);
            } elseif ($evento->estatus === 'activo' && ! $propuesto->fecha_hora->equalTo($evento->fecha_hora) && $propuesto->yaComenzo()) {
                throw new ConfiguracionComercialException('La fecha y hora del evento debe ser posterior a la fecha actual.', 422);
            }
        } catch (ConfiguracionComercialException $e) {
            return $this->respuestaConfiguracion($e);
        }

        $evento->update($validated);

        return response()->json([
            'message' => 'Evento actualizado correctamente.',
            'evento' => $evento->load('teatro'),
        ], 200);
    }

    /**
     * Reglas de transición de estatus, compartidas por la edición completa y el cambio rápido.
     * - Activar un evento exige configuración comercial completa (toda butaca con zona de tarifa > 0).
     * - Regresar a borrador es imposible si ya hay ventas o apartados.
     *
     * @throws ConfiguracionComercialException
     */
    private function aplicarReglasDeEstatus(Evento $evento, string $nuevo): void
    {
        $this->exigirNoCancelado($evento);

        if ($nuevo === 'activo' && $evento->estatus !== 'activo') {
            app(EventoComercialService::class)->exigirPublicable($evento);
        }

        if ($nuevo === 'borrador' && $evento->estatus !== 'borrador') {
            $conVentas = DB::table('ventas')
                ->where('evento_id', $evento->id)->whereIn('estatus_pago', ['pagado', 'pendiente'])->exists();
            if ($conVentas) {
                throw new ConfiguracionComercialException('No se puede regresar a borrador: el evento ya tiene ventas.', 409);
            }
        }
    }

    /** La cancelación es definitiva: no se edita ni vuelve a la venta. */
    private function exigirNoCancelado(Evento $evento): void
    {
        if ($evento->estatus === 'cancelado') {
            throw new ConfiguracionComercialException('Un evento cancelado no se puede modificar.', 409);
        }
    }

    /**
     * POST /organizador/eventos/{id}/cancelar — detiene la venta, revoca boletos, pide los reembolsos y avisa.
     */
    public function cancelar(Request $request, $id, CancelacionEventoService $cancelacion)
    {
        $evento = $this->buscarEventoAutorizado($request->user(), $id);

        if (! $evento) {
            return response()->json(['message' => 'Evento no encontrado o no autorizado.'], 404);
        }

        $validated = $request->validate(
            ['motivo' => 'required|string|min:5|max:500'],
            ['motivo.required' => 'Escribe el motivo de la cancelación: se envía a los compradores.', 'motivo.min' => 'Describe el motivo en al menos 5 caracteres.']
        );

        try {
            $resumen = $cancelacion->cancelar($evento, $request->user(), $validated['motivo']);
        } catch (ConfiguracionComercialException $e) {
            return $this->respuestaConfiguracion($e);
        }

        return response()->json(['message' => 'Evento cancelado.', 'resumen' => $resumen, 'evento' => $evento->fresh()], 200);
    }

    private function respuestaConfiguracion(ConfiguracionComercialException $e)
    {
        return response()->json([
            'message' => $e->getMessage(),
            'errors' => ['publicacion' => $e->errores ?: [$e->getMessage()]],
            'detalle' => $e->detalle,
        ], $e->status);
    }

    /**
     * PATCH /organizador/eventos/{id}/estatus — cambio rápido borrador/activo/finalizado.
     */
    public function cambiarEstatus(Request $request, $id)
    {
        $usuario = $request->user();
        $evento = $this->buscarEventoAutorizado($usuario, $id);

        if (! $evento) {
            return response()->json(['message' => 'Evento no encontrado o no autorizado.'], 404);
        }

        $validated = $request->validate(['estatus' => 'required|in:borrador,activo,finalizado']);
        $nuevo = $validated['estatus'];

        try {
            $this->aplicarReglasDeEstatus($evento, $nuevo);
        } catch (ConfiguracionComercialException $e) {
            return $this->respuestaConfiguracion($e);
        }

        $evento->update(['estatus' => $nuevo]);

        return response()->json(['message' => 'Estatus actualizado.', 'evento' => $evento->fresh()], 200);
    }

    /**
     * Eliminar un evento
     */
    public function destroy(Request $request, $id)
    {
        $usuario = $request->user();

        $evento = $this->buscarEventoAutorizado($usuario, $id);

        if (! $evento) {
            return response()->json(['message' => 'Evento no encontrado o no autorizado.'], 404);
        }

        // 🛡️ RN-14: bloquear borrado si existen boletos reservados o vendidos
        // (evita destruir en cascada registros de venta y accesos emitidos)
        $tieneInventarioComprometido = DB::table('asientos_evento')
            ->where('evento_id', $evento->id)
            ->whereIn('estado', ['reservado', 'vendido'])
            ->exists();

        if ($tieneInventarioComprometido) {
            return response()->json([
                'message' => 'No se puede eliminar este evento: existen boletos reservados o vendidos. Esta acción destruiría registros de venta y accesos emitidos.',
            ], 409);
        }

        // Soft delete: el evento se archiva (desaparece del catálogo y del panel) conservando su inventario e histórico.
        $evento->delete();

        return response()->json(['message' => 'Evento eliminado correctamente.'], 200);
    }

    /**
     * GET /api/eventos/{id}/mapa
     * FASE 3: Obtener estructura completa de mapa unificado del recinto con sus asientos, tarifas y estados en tiempo real
     */
    public function getMapaEvento($id)
    {
        $evento = Evento::find($id);

        if (! $evento || $evento->estatus !== 'activo' || $evento->yaComenzo()) {
            return response()->json(['message' => 'El evento no se encuentra activo o no existe.'], 404);
        }

        return $this->mapaModeloPorEvento($evento);
    }

    /**
     * GET /api/eventos/{id}/mapa — celdas del plano que el evento fijó + zonas/tarifas del propio evento
     * + inventario en tiempo real. Una butaca sin zona, o cuya zona no tiene tarifa > 0, jamás se muestra
     * como disponible ('no_disponible'); las celdas que no son butaca (pasillo, escenario, vacío) se
     * marcan es_pasillo = true y llevan su tipo como estatus.
     */
    private function mapaModeloPorEvento(Evento $evento)
    {
        $layout = LayoutRecinto::findOrFail($evento->layout_id);
        $teatro = Teatro::findOrFail($evento->teatro_id);
        $zonas = ZonaEvento::where('evento_id', $evento->id)->orderBy('orden')->get();
        $zonasById = $zonas->keyBy('id');
        // Filas planas, sin modelos: es la consulta más pedida en una preventa y un recinto grande trae miles de filas.
        $inventario = AsientoEvento::where('evento_id', $evento->id)->toBase()->get(['asiento_id', 'zona_evento_id', 'estado', 'reservado_hasta'])->keyBy('asiento_id');
        $capacidad = $inventario->countBy(fn ($i) => (string) $i->zona_evento_id);

        $celdas = Asiento::where('layout_id', $evento->layout_id)->orderBy('fila_idx')->orderBy('col_idx')->toBase()->get(['id', 'tipo', 'fila', 'numero', 'codigo']);

        // Los instantes se guardan en UTC con el formato de la conexión: se comparan como texto.
        $ahora = now()->format((new AsientoEvento)->getDateFormat());
        $asientos = $celdas->map(function ($a) use ($inventario, $zonasById, $ahora) {
            if ($a->tipo !== 'asiento') {
                return [
                    'id' => $a->id, 'zona_evento_id' => null, 'nombre_zona' => 'Sin Zona', 'nivel_proximidad' => 'N/A',
                    'precio_base' => 0.0, 'fila' => $a->fila, 'numero' => $a->numero, 'etiqueta' => $a->codigo,
                    'tipo' => $a->tipo, 'es_pasillo' => true, 'estatus' => $a->tipo,
                ];
            }

            $inv = $inventario->get($a->id);
            $zona = $inv?->zona_evento_id ? $zonasById->get($inv->zona_evento_id) : null;
            $vendible = $inv && $zona && (float) $zona->precio_base > 0;

            return [
                'id' => $a->id, 'zona_evento_id' => $zona?->id,
                'nombre_zona' => $zona?->nombre ?? 'Sin Zona', 'nivel_proximidad' => $zona?->nivel_proximidad ?? 'N/A',
                'precio_base' => $zona ? (float) $zona->precio_base : 0.0, 'fila' => $a->fila, 'numero' => $a->numero,
                'etiqueta' => $a->codigo, 'tipo' => 'asiento', 'es_pasillo' => false,
                // Una reserva vencida cuenta como libre aunque la limpieza programada aún no haya corrido.
                'estatus' => ! $vendible ? 'no_disponible'
                    : (($inv->estado === 'reservado' && $inv->reservado_hasta && $inv->reservado_hasta < $ahora) ? 'disponible' : $inv->estado),
            ];
        })->values();

        return response()->json([
            'evento' => [
                'id' => $evento->id, 'titulo' => $evento->titulo, 'subtitulo' => $evento->subtitulo, 'descripcion' => $evento->descripcion,
                'categoria' => $evento->categoria, 'clasificacion' => $evento->clasificacion, 'duracion_minutos' => $evento->duracion_minutos, 'imagen_url' => $evento->imagen_url, 'fecha_hora' => $evento->fecha_hora?->toIso8601String(),
                // Con porcentaje el cargo de cada boleto viaja ya calculado en cada zona (`comision_unitaria`): el cliente no recalcula.
                'comision_por_boleto' => $evento->comision_porcentaje !== null ? 0.0 : (float) $evento->comision_por_boleto,
                'comision_porcentaje' => $evento->comision_porcentaje !== null ? (float) $evento->comision_porcentaje : null,
                'max_boletos_por_orden' => (int) ($evento->max_boletos_por_orden ?: 7),
                'apertura_puertas_minutos' => $evento->apertura_puertas_minutos,
            ],
            'teatro' => [
                'id' => $teatro->id, 'nombre' => $teatro->nombre, 'ubicacion' => $teatro->ubicacion, 'ciudad' => $teatro->ciudad, 'telefono' => $teatro->telefono,
                'layout_id' => $layout->id, 'filas' => $layout->filas, 'columnas' => $layout->columnas,
                'tipo_escenario' => $layout->tipo_escenario,
            ],
            'zonas' => $zonas->map(fn ($z) => [
                'id' => $z->id, 'nombre_zona' => $z->nombre, 'nivel_proximidad' => $z->nivel_proximidad, 'color' => $z->color,
                'precio_base' => (float) $z->precio_base, 'comision_unitaria' => $evento->comision_porcentaje !== null ? $evento->comisionPorBoleto((float) $z->precio_base) : (float) $z->comision_unitaria,
                'capacidad_asientos' => (int) ($capacidad[$z->id] ?? 0),
            ])->values(),
            'asientos' => $asientos,
        ], 200);
    }
}
