<?php

namespace Tests\Feature;

use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\Teatro;
use App\Models\User;
use App\Services\EventoComercialService;
use App\Services\LayoutRecintoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Contrato del mapa público /api/eventos/{id}/mapa: celdas en orden estable, pasillos y escenario como
 * no vendibles (sin inventario) y metadatos de geometría del plano que el evento fijó.
 */
class MapaEventoTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    /** Recinto frontal de 2 filas × 6 asientos con pasillos en las columnas 3 y 6 → 8 columnas de plano. */
    private function eventoConPasillos(): Evento
    {
        $org = User::factory()->organizador()->create();
        $this->suscripcionVigente($org);
        $teatro = Teatro::create(['usuario_id' => $org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 100]);
        app(LayoutRecintoService::class)->crearInicial($teatro, ['tipo' => 'frontal', 'filas' => 2, 'asientos_por_fila' => 6, 'pasillos' => [3, 6]]);
        $teatro->refresh();

        $evento = Evento::create([
            'teatro_id' => $teatro->id, 'layout_id' => $teatro->layout_activo_id, 'titulo' => 'X', 'imagen_url' => 'x',
            'categoria' => 'Otro', 'fecha_hora' => now()->addDay(), 'estatus' => 'borrador',
        ]);
        $svc = app(EventoComercialService::class);
        $svc->inicializarInventario($evento);
        $zona = $svc->crearZona($evento, ['nombre' => 'General', 'precio_base' => 100]);
        $svc->asignar($evento, [['zona_evento_id' => $zona->id, 'filas' => ['A', 'B']]]);

        return $svc->publicar($evento);
    }

    public function test_las_celdas_llegan_en_orden_de_fila_y_columna_con_pasillos_y_escenario_marcados(): void
    {
        $evento = $this->eventoConPasillos();

        $res = $this->getJson("/api/eventos/{$evento->id}/mapa")->assertOk();
        $res->assertJsonPath('teatro.columnas', 8)->assertJsonPath('teatro.filas', 3)->assertJsonPath('teatro.tipo_escenario', 'frontal');

        $celdas = collect($res->json('asientos'));
        $this->assertCount(24, $celdas); // 3 filas de plano (escenario + 2 de butacas) × 8 columnas

        // Orden estable fila a fila: las 8 primeras son la fila del escenario (escenario centrado, resto vacío).
        $this->assertSame(['escenario'], $celdas->take(8)->pluck('tipo')->unique()->reject(fn ($t) => $t === 'vacio')->values()->all());
        // En la fila A los pasillos caen exactamente en sus posiciones (columnas 3 y 6, base 1) sin desplazar a las butacas.
        $filaA = $celdas->slice(8, 8)->values();
        $this->assertSame([2, 5], $filaA->keys()->filter(fn ($i) => $filaA[$i]['es_pasillo'])->values()->all());
        $this->assertSame('pasillo', $filaA[2]['estatus']);
        $this->assertSame(['A1', 'A2', null, 'A3', 'A4', null, 'A5', 'A6'], $filaA->map(fn ($c) => $c['tipo'] === 'asiento' ? $c['etiqueta'] : null)->all()); // la numeración salta los pasillos
    }

    public function test_pasillos_escenario_y_vacios_no_generan_inventario_vendible(): void
    {
        $evento = $this->eventoConPasillos();

        $this->assertSame(12, AsientoEvento::where('evento_id', $evento->id)->count()); // 2 filas × 6 butacas
        $noButacas = Asiento::where('layout_id', $evento->layout_id)->where('tipo', '!=', 'asiento')->pluck('id');
        $this->assertGreaterThan(0, $noButacas->count());
        $this->assertSame(0, AsientoEvento::where('evento_id', $evento->id)->whereIn('asiento_id', $noButacas)->count());
    }

    public function test_el_mapa_de_un_evento_en_borrador_o_inexistente_responde_404(): void
    {
        $evento = $this->eventoConPasillos();
        $evento->update(['estatus' => 'borrador']);

        $this->getJson("/api/eventos/{$evento->id}/mapa")->assertNotFound();
        $this->getJson('/api/eventos/999999/mapa')->assertNotFound();
    }

    /** Ola 3 · el mapa se arma con filas planas: mismos tipos en la respuesta y el apartado vencido cuenta como libre. */
    public function test_el_estado_de_cada_butaca_y_los_tipos_del_contrato(): void
    {
        $evento = $this->eventoConPasillos();
        [$vencida, $vigente, $vendida] = AsientoEvento::where('evento_id', $evento->id)->orderBy('asiento_id')->take(3)->get()->all();
        $vencida->update(['estado' => 'reservado', 'reservado_hasta' => now()->subSecond()]);
        $vigente->update(['estado' => 'reservado', 'reservado_hasta' => now()->addMinute()]);
        $vendida->update(['estado' => 'vendido', 'reservado_hasta' => null]);

        $res = $this->getJson("/api/eventos/{$evento->id}/mapa")->assertOk();
        $celdas = collect($res->json('asientos'))->keyBy('id');

        $this->assertSame('disponible', $celdas[$vencida->asiento_id]['estatus']);
        $this->assertSame('reservado', $celdas[$vigente->asiento_id]['estatus']);
        $this->assertSame('vendido', $celdas[$vendida->asiento_id]['estatus']);
        $butaca = $celdas[$vendida->asiento_id];
        $this->assertIsInt($butaca['id']);
        $this->assertIsInt($butaca['numero']);
        $this->assertIsString($butaca['etiqueta']);
        $this->assertSame(12, $res->json('zonas.0.capacidad_asientos'));
    }

    public function test_el_mapa_no_consulta_la_base_por_cada_butaca(): void
    {
        $evento = $this->eventoConPasillos();
        DB::enableQueryLog();
        $this->getJson("/api/eventos/{$evento->id}/mapa")->assertOk();

        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));
    }
}
