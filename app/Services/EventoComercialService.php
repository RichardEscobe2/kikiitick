<?php

namespace App\Services;

use App\Exceptions\ConfiguracionComercialException;
use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\DetalleVenta;
use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use App\Models\ZonaEvento;
use Illuminate\Support\Facades\DB;

/**
 * Capa COMERCIAL del evento: zonas + tarifas por evento y su asignación sobre las butacas del
 * layout físico que el evento hereda. El recinto no conoce zonas ni precios.
 *
 * Regla de negocio central: NINGUNA butaca puede publicarse (ni quedar vendible) sin una zona
 * asignada con precio_base > 0. Se exige al publicar y se protege después (no se puede bajar una
 * tarifa a 0 ni asignar butacas a una zona sin tarifa en un evento activo).
 */
class EventoComercialService
{
    private const PALETA = ['#8b5cf6', '#2563eb', '#059669', '#d97706', '#db2777', '#0891b2'];

    private const ESTADOS_BLOQUEADOS = ['reservado', 'vendido'];

    // ── Inventario ───────────────────────────────────────────────────────────────

    /** Crea (si faltan) las filas de inventario de las butacas del layout del evento. Devuelve cuántas creó. */
    public function inicializarInventario(Evento $evento): int
    {
        if (! $evento->layout_id) {
            return 0;
        }

        $existentes = AsientoEvento::where('evento_id', $evento->id)->pluck('asiento_id')->flip();
        $now = now();
        $nuevos = Asiento::where('layout_id', $evento->layout_id)->where('tipo', 'asiento')->pluck('id')
            ->reject(fn ($id) => $existentes->has($id))
            ->map(fn ($id) => [
                'evento_id' => $evento->id, 'asiento_id' => $id, 'estado' => 'disponible',
                'created_at' => $now, 'updated_at' => $now,
            ])->values();

        foreach ($nuevos->chunk(500) as $lote) {
            AsientoEvento::insert($lote->all());
        }

        return $nuevos->count();
    }

    // ── Zonas ────────────────────────────────────────────────────────────────────

    /** @param array{nombre:string,nivel_proximidad?:string,color?:?string,precio_base:numeric} $datos */
    public function crearZona(Evento $evento, array $datos): ZonaEvento
    {
        $this->exigirTarifaPositiva((float) $datos['precio_base']);
        $this->exigirComisionValida($datos['comision_unitaria'] ?? 0);
        $this->exigirNombreLibre($evento, $datos['nombre']);

        // «Orden en el mapa» (O-D3): el que indique el organizador o, si no, el siguiente libre.
        $siguiente = ZonaEvento::where('evento_id', $evento->id)->exists() ? (int) ZonaEvento::where('evento_id', $evento->id)->max('orden') + 1 : 0;
        $orden = isset($datos['orden']) ? (int) $datos['orden'] : $siguiente;

        return ZonaEvento::create([
            'evento_id' => $evento->id,
            'nombre' => trim($datos['nombre']),
            'nivel_proximidad' => $datos['nivel_proximidad'] ?? '3x',
            'color' => $datos['color'] ?? self::PALETA[$orden % count(self::PALETA)],
            'precio_base' => $datos['precio_base'],
            'comision_unitaria' => $datos['comision_unitaria'] ?? 0,
            'orden' => $orden,
        ]);
    }

    public function actualizarZona(ZonaEvento $zona, array $datos): ZonaEvento
    {
        $evento = Evento::findOrFail($zona->evento_id);

        if (array_key_exists('precio_base', $datos)) {
            $this->exigirTarifaPositiva((float) $datos['precio_base']);
        }
        if (array_key_exists('comision_unitaria', $datos)) {
            $this->exigirComisionValida($datos['comision_unitaria']);
        }
        if (isset($datos['nombre']) && trim($datos['nombre']) !== $zona->nombre) {
            $this->exigirNombreLibre($evento, $datos['nombre'], $zona->id);
        }

        $zona->update(array_filter([
            'nombre' => isset($datos['nombre']) ? trim($datos['nombre']) : null,
            'nivel_proximidad' => $datos['nivel_proximidad'] ?? null,
            'color' => $datos['color'] ?? null,
            'precio_base' => $datos['precio_base'] ?? null,
            'comision_unitaria' => $datos['comision_unitaria'] ?? null,
            'orden' => $datos['orden'] ?? null,
        ], fn ($v) => $v !== null));

        return $zona->fresh();
    }

    public function eliminarZona(ZonaEvento $zona): void
    {
        DB::transaction(function () use ($zona) {
            if (DetalleVenta::where('zona_evento_id', $zona->id)->exists()) {
                throw new ConfiguracionComercialException('No se puede eliminar la zona: ya tiene ventas asociadas.', 409);
            }
            if (AsientoEvento::where('zona_evento_id', $zona->id)->whereIn('estado', self::ESTADOS_BLOQUEADOS)->exists()) {
                throw new ConfiguracionComercialException('No se puede eliminar la zona: tiene butacas reservadas o vendidas.', 409);
            }

            AsientoEvento::where('zona_evento_id', $zona->id)->update(['zona_evento_id' => null]);
            $zona->delete();
        });
    }

    // ── Asignación de zonas sobre las butacas ────────────────────────────────────

    /**
     * @param  array<int,array{zona_evento_id:?int, asiento_ids?:array<int,int>, filas?:array<int,string>}>  $asignaciones
     * @return int butacas actualizadas
     */
    public function asignar(Evento $evento, array $asignaciones): int
    {
        return DB::transaction(function () use ($evento, $asignaciones) {
            $this->inicializarInventario($evento);
            $total = 0;

            foreach ($asignaciones as $a) {
                $zona = null;
                if (! empty($a['zona_evento_id'])) {
                    $zona = ZonaEvento::where('evento_id', $evento->id)->find($a['zona_evento_id']);
                    if (! $zona) {
                        throw new ConfiguracionComercialException('La zona indicada no pertenece a este evento.', 422);
                    }
                    if ($evento->estatus === 'activo' && (float) $zona->precio_base <= 0) {
                        throw new ConfiguracionComercialException("La zona «{$zona->nombre}» no tiene tarifa: no se pueden asignar butacas en un evento activo.", 422);
                    }
                }

                $ids = $this->resolverAsientos($evento, $a);
                if (! $ids) {
                    continue;
                }

                if (AsientoEvento::where('evento_id', $evento->id)->whereIn('asiento_id', $ids)->whereIn('estado', self::ESTADOS_BLOQUEADOS)->lockForUpdate()->exists()) {
                    throw new ConfiguracionComercialException('Hay butacas reservadas o vendidas en la selección: no se puede cambiar su zona.', 409);
                }

                $total += AsientoEvento::where('evento_id', $evento->id)->whereIn('asiento_id', $ids)
                    ->update(['zona_evento_id' => $zona?->id]);
            }

            return $total;
        });
    }

    /** @return array<int,int> ids de asientos físicos (solo butacas del layout del evento) */
    private function resolverAsientos(Evento $evento, array $a): array
    {
        $ids = [];

        if (! empty($a['asiento_ids'])) {
            $pedidos = array_values(array_unique(array_map('intval', $a['asiento_ids'])));
            $validos = Asiento::where('layout_id', $evento->layout_id)->where('tipo', 'asiento')->whereIn('id', $pedidos)->pluck('id')->all();
            if (count($validos) !== count($pedidos)) {
                throw new ConfiguracionComercialException('Hay asientos que no son butacas de este evento (otro plano, escenario o pasillo).', 422);
            }
            $ids = array_merge($ids, $validos);
        }

        if (! empty($a['filas'])) {
            $filas = array_map(fn ($f) => strtoupper(trim((string) $f)), $a['filas']);
            $deFilas = Asiento::where('layout_id', $evento->layout_id)->where('tipo', 'asiento')->whereIn('fila', $filas)->pluck('id')->all();
            $existentes = Asiento::where('layout_id', $evento->layout_id)->where('tipo', 'asiento')->whereIn('fila', $filas)->distinct()->pluck('fila')->all();
            if (array_diff($filas, $existentes)) {
                throw new ConfiguracionComercialException('Alguna de las filas indicadas no existe en el plano del evento.', 422);
            }
            $ids = array_merge($ids, $deFilas);
        }

        return array_values(array_unique($ids));
    }

    // ── Publicación ──────────────────────────────────────────────────────────────

    /** @return array{errores:array<int,string>, detalle:array<string,mixed>} */
    public function validarPublicacion(Evento $evento): array
    {
        $errores = [];
        $detalle = ['asientos_sin_zona' => 0, 'zonas_sin_precio' => [], 'butacas' => 0];

        $layout = $evento->layout_id ? LayoutRecinto::find($evento->layout_id) : null;
        if (! $layout) {
            return ['errores' => ['El evento no tiene un plano de recinto asignado.'], 'detalle' => $detalle];
        }
        if ($layout->estado === 'borrador') {
            $errores[] = 'El plano del recinto sigue en borrador: publícalo antes de publicar el evento.';
        }

        $this->inicializarInventario($evento);
        $butacas = AsientoEvento::where('evento_id', $evento->id)->count();
        $detalle['butacas'] = $butacas;

        if ($butacas === 0) {
            $errores[] = 'El plano no tiene butacas que vender.';
        }
        if (! ZonaEvento::where('evento_id', $evento->id)->exists()) {
            $errores[] = 'Crea al menos una zona con tarifa.';
        }

        $sinZona = AsientoEvento::where('evento_id', $evento->id)->whereNull('zona_evento_id')->count();
        $detalle['asientos_sin_zona'] = $sinZona;
        if ($sinZona > 0) {
            $errores[] = "Hay {$sinZona} butaca(s) sin zona asignada.";
        }

        $sinPrecio = ZonaEvento::where('evento_id', $evento->id)->where('precio_base', '<=', 0)
            ->whereIn('id', AsientoEvento::where('evento_id', $evento->id)->whereNotNull('zona_evento_id')->select('zona_evento_id'))
            ->orderBy('orden')->pluck('nombre')->all();
        $detalle['zonas_sin_precio'] = $sinPrecio;
        if ($sinPrecio) {
            $errores[] = 'Estas zonas tienen butacas pero no tienen tarifa (precio mayor a 0): '.implode(', ', $sinPrecio).'.';
        }

        // Vigencia: solo se vende una función futura y con la renta anual del recinto al corriente.
        if ($evento->estatus === 'cancelado') {
            $errores[] = 'El evento está cancelado.';
        }
        $detalle['fecha_vigente'] = ! $evento->yaComenzo();
        if (! $detalle['fecha_vigente']) {
            $errores[] = 'La fecha y hora del evento ya pasaron: corrígelas antes de publicarlo.';
        }
        $detalle['suscripcion_vigente'] = $this->suscripcionVigente($evento);
        if (! $detalle['suscripcion_vigente']) {
            $errores[] = 'No hay una suscripción anual vigente para este recinto. Renueva tu suscripción para publicar eventos.';
        }

        return ['errores' => $errores, 'detalle' => $detalle];
    }

    private function suscripcionVigente(Evento $evento): bool
    {
        $teatro = Teatro::find($evento->teatro_id);

        return $teatro !== null && app(SuscripcionService::class)->vigenteParaRecinto($teatro) !== null;
    }

    /**
     * Requisitos de publicación como lista legible para el asistente de eventos. Las mismas reglas que exigirPublicable():
     * el checklist nunca promete algo que la publicación no verifique.
     *
     * @return array{publicable:bool, items:array<int,array{clave:string,titulo:string,ok:bool,detalle:string}>}
     */
    public function checklist(Evento $evento): array
    {
        $r = $this->validarPublicacion($evento);
        $d = $r['detalle'];
        $layout = $evento->layout_id ? LayoutRecinto::find($evento->layout_id) : null;
        $tieneZonas = ZonaEvento::where('evento_id', $evento->id)->exists();

        $item = fn (string $clave, string $titulo, bool $ok, string $siOk, string $siNo) => [
            'clave' => $clave, 'titulo' => $titulo, 'ok' => $ok, 'detalle' => $ok ? $siOk : $siNo,
        ];

        $items = [
            $item('plano_publicado', 'Plano del recinto publicado', $layout !== null && $layout->estado !== 'borrador',
                $layout ? "Plano v{$layout->version} publicado." : '', $layout ? 'El plano sigue en borrador: publícalo antes de publicar el evento.' : 'El evento no tiene un plano asignado.'),
            $item('butacas', 'El plano tiene butacas', $d['butacas'] > 0, "{$d['butacas']} butacas disponibles para vender.", 'El plano no tiene butacas que vender.'),
            $item('zonas', 'Al menos una zona con tarifa', $tieneZonas, 'Hay zonas configuradas.', 'Crea al menos una zona con tarifa.'),
            $item('butacas_con_zona', 'Toda butaca tiene zona', $d['butacas'] > 0 && $d['asientos_sin_zona'] === 0,
                'Todas las butacas tienen zona asignada.', $d['butacas'] === 0 ? 'No hay butacas.' : "Faltan {$d['asientos_sin_zona']} butaca(s) por asignar a una zona."),
            $item('tarifas', 'Toda zona usada tiene precio mayor a $0', $d['zonas_sin_precio'] === [],
                'Todas las zonas tienen tarifa.', 'Sin tarifa: '.implode(', ', $d['zonas_sin_precio']).'.'),
            $item('fecha_vigente', 'La función es futura', $d['fecha_vigente'] ?? false, 'La fecha del evento está vigente.', 'La fecha y hora del evento ya pasaron.'),
            $item('suscripcion', 'Suscripción anual vigente', $d['suscripcion_vigente'] ?? false, 'La suscripción del recinto está al corriente.', 'Renueva la suscripción anual de este recinto.'),
        ];

        return ['publicable' => $r['errores'] === [], 'items' => $items];
    }

    /** @throws ConfiguracionComercialException */
    public function publicar(Evento $evento): Evento
    {
        return DB::transaction(function () use ($evento) {
            $evento = Evento::whereKey($evento->id)->lockForUpdate()->firstOrFail();
            $this->exigirPublicable($evento);
            $evento->update(['estatus' => 'activo']);

            return $evento->fresh();
        });
    }

    /** Lanza si el evento no cumple la regla de publicación (la reutilizan PATCH estatus y PUT evento). */
    public function exigirPublicable(Evento $evento): void
    {
        $r = $this->validarPublicacion($evento);
        if ($r['errores']) {
            throw new ConfiguracionComercialException($r['errores'][0], 422, $r['errores'], $r['detalle']);
        }
    }

    // ── Lectura para el configurador ─────────────────────────────────────────────

    public function configuracion(Evento $evento): array
    {
        $this->inicializarInventario($evento);
        $layout = LayoutRecinto::find($evento->layout_id);

        $inventario = AsientoEvento::where('evento_id', $evento->id)->get(['asiento_id', 'zona_evento_id', 'estado'])->keyBy('asiento_id');
        $celdas = Asiento::where('layout_id', $evento->layout_id)->orderBy('fila_idx')->orderBy('col_idx')
            ->get(['id', 'codigo', 'fila', 'fila_idx', 'col_idx', 'tipo'])
            ->map(function ($a) use ($inventario) {
                $inv = $inventario->get($a->id);

                return [
                    'asiento_id' => $a->id, 'fila' => (int) $a->fila_idx, 'columna' => (int) $a->col_idx, 'tipo' => $a->tipo,
                    'rotulo_fila' => $a->fila, 'codigo' => $a->tipo === 'asiento' ? $a->codigo : null,
                    'zona_evento_id' => $inv?->zona_evento_id, 'estado' => $inv?->estado,
                ];
            });

        $conteos = $inventario->groupBy('zona_evento_id')->map->count();
        $zonas = ZonaEvento::where('evento_id', $evento->id)->orderBy('orden')->get()->map(fn ($z) => [
            'id' => $z->id, 'nombre' => $z->nombre, 'nivel_proximidad' => $z->nivel_proximidad, 'color' => $z->color,
            'precio_base' => (float) $z->precio_base, 'comision_unitaria' => (float) $z->comision_unitaria,
            'orden' => $z->orden, 'asientos' => (int) ($conteos[$z->id] ?? 0),
        ]);

        return [
            'evento' => ['id' => $evento->id, 'titulo' => $evento->titulo, 'estatus' => $evento->estatus, 'teatro_id' => $evento->teatro_id],
            'layout' => $layout ? ['id' => $layout->id, 'version' => $layout->version, 'filas' => $layout->filas, 'columnas' => $layout->columnas, 'tipo_escenario' => $layout->tipo_escenario, 'estado' => $layout->estado] : null,
            'celdas' => $celdas,
            'zonas' => $zonas,
            'publicacion' => $this->validarPublicacion($evento),
        ];
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    /** Regla de negocio: toda zona tiene una tarifa mayor a 0 (en borrador o activo, por API o por servicio). */
    private function exigirTarifaPositiva(float $precio): void
    {
        if ($precio <= 0) {
            throw new ConfiguracionComercialException('La tarifa de la zona debe ser mayor a 0.', 422);
        }
    }

    private function exigirComisionValida(mixed $comision): void
    {
        if (! is_numeric($comision) || (float) $comision < 0) {
            throw new ConfiguracionComercialException('La comisión por boleto no puede ser negativa.', 422);
        }
    }

    private function exigirNombreLibre(Evento $evento, string $nombre, ?int $exceptoId = null): void
    {
        $q = ZonaEvento::where('evento_id', $evento->id)->where('nombre', trim($nombre));
        if ($exceptoId) {
            $q->where('id', '!=', $exceptoId);
        }
        if ($q->exists()) {
            throw new ConfiguracionComercialException('Ya existe una zona con ese nombre en este evento.', 422);
        }
    }
}
