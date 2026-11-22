<?php

namespace Tests\Feature;

use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\DetalleVenta;
use App\Models\Evento;
use App\Models\Teatro;
use App\Models\User;
use App\Models\Venta;
use App\Models\ZonaEvento;
use App\Services\LayoutRecintoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Capa COMERCIAL: zonas y tarifas viven en el evento (no en el recinto) y se asignan sobre las
 * butacas del layout que el evento hereda. Regla de negocio: ninguna butaca se publica ni se
 * vende sin una zona con precio > 0.
 */
class ConfiguracionComercialEventoTest extends TestCase
{
    use RefreshDatabase;

    private User $org;

    private Teatro $teatro;

    private Evento $evento;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = User::factory()->organizador()->conSuscripcion(10)->create();

        // Recinto frontal 3 filas × 4 asientos → filas A, B, C (12 butacas) + fila de escenario.
        // Los recintos los recibe el organizador al aprobarse su solicitud: aquí se crean con el servicio real.
        $this->teatro = $this->recintoDe($this->org, 'Foro Prueba', 3, 4);

        $res = $this->actingAs($this->org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $this->teatro->id, 'titulo' => 'Concierto', 'imagen_url' => 'https://e.com/i.jpg',
            'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(10)->toDateTimeString(), 'comision_por_boleto' => 10,
            'estatus' => 'activo', // se debe ignorar: un evento nace en borrador hasta publicarse
        ])->assertCreated();
        $this->evento = Evento::findOrFail($res->json('evento.id'));
    }

    private function recintoDe(User $org, string $nombre, int $filas, int $porFila): Teatro
    {
        $teatro = Teatro::create(['usuario_id' => $org->id, 'nombre' => $nombre, 'ubicacion' => 'CDMX', 'capacidad_total' => 100]);
        app(LayoutRecintoService::class)->crearInicial($teatro, ['tipo' => 'frontal', 'filas' => $filas, 'asientos_por_fila' => $porFila]);

        return $teatro->fresh();
    }

    private function zona(string $nombre, float $precio, string $nivel = '2x', ?int $eventoId = null)
    {
        return $this->actingAs($this->org)->postJson('/api/organizador/eventos/'.($eventoId ?? $this->evento->id).'/zonas', [
            'nombre' => $nombre, 'nivel_proximidad' => $nivel, 'precio_base' => $precio,
        ]);
    }

    private function asignarFilas(int $zonaId, array $filas)
    {
        return $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}/zonas/asignacion", [
            'asignaciones' => [['zona_evento_id' => $zonaId, 'filas' => $filas]],
        ]);
    }

    private function publicar()
    {
        return $this->actingAs($this->org)->postJson("/api/organizador/eventos/{$this->evento->id}/publicar");
    }

    /** Configura el evento completo: una zona con precio y todas las butacas asignadas. */
    private function configurarCompleto(float $precio = 300): ZonaEvento
    {
        $z = ZonaEvento::findOrFail($this->zona('General', $precio)->json('zona.id'));
        $this->asignarFilas($z->id, ['A', 'B', 'C'])->assertOk();

        return $z;
    }

    // ---------- Creación del evento: hereda el layout y materializa el inventario ----------

    public function test_el_evento_fija_el_layout_activo_materializa_inventario_y_nace_en_borrador(): void
    {
        $this->assertSame($this->teatro->layout_activo_id, $this->evento->layout_id);
        $this->assertSame('borrador', $this->evento->estatus);
        $this->assertSame(12, AsientoEvento::where('evento_id', $this->evento->id)->count());      // solo butacas; escenario/pasillos no
        $this->assertSame(12, AsientoEvento::where('evento_id', $this->evento->id)->whereNull('zona_evento_id')->count());
        $this->assertSame(0, ZonaEvento::where('evento_id', $this->evento->id)->count());          // nada de zonas amarradas al recinto
    }

    public function test_el_listado_informa_las_butacas_comprometidas_para_el_bloqueo_rn14(): void
    {
        $this->actingAs($this->org)->getJson('/api/organizador/eventos')->assertOk()
            ->assertJsonPath('0.resumen.butacas_comprometidas', 0);

        AsientoEvento::where('evento_id', $this->evento->id)->limit(2)->update(['estado' => 'vendido']);

        $this->actingAs($this->org)->getJson('/api/organizador/eventos')->assertOk()
            ->assertJsonPath('0.resumen.butacas_comprometidas', 2);
    }

    public function test_no_se_puede_cambiar_el_recinto_de_un_evento_ya_fijado(): void
    {
        $otro = $this->recintoDe($this->org, 'Otro Foro', 2, 3)->id;

        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}", [
            'teatro_id' => $otro, 'titulo' => 'Concierto', 'categoria' => 'Concierto',
            'fecha_hora' => now()->addDays(10)->toDateTimeString(), 'estatus' => 'borrador',
        ])->assertStatus(422);
    }

    public function test_crear_un_evento_sin_imagen_usa_la_ilustracion_por_defecto(): void
    {
        $res = $this->actingAs($this->org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $this->teatro->id, 'titulo' => 'Sin imagen', 'categoria' => 'Teatro',
            'fecha_hora' => now()->addDays(15)->toDateTimeString(),
        ])->assertCreated();

        $this->assertSame('/images/evento-placeholder.svg', $res->json('evento.imagen_url'));
        $this->assertFileExists(public_path('images/evento-placeholder.svg'));
    }

    // ---------- Zonas y tarifas del evento ----------

    public function test_crea_edita_y_lista_zonas_del_evento(): void
    {
        $r = $this->zona('VIP', 800, '1x')->assertCreated();
        $id = $r->json('zona.id');
        $r->assertJsonPath('zona.nombre', 'VIP')->assertJsonPath('zona.nivel_proximidad', '1x');

        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['nombre' => 'VIP Oro', 'precio_base' => 950])
            ->assertOk()->assertJsonPath('zona.nombre', 'VIP Oro');
        $this->assertEquals(950, ZonaEvento::find($id)->precio_base);

        $this->actingAs($this->org)->getJson("/api/organizador/eventos/{$this->evento->id}/configuracion")->assertOk()
            ->assertJsonPath('zonas.0.nombre', 'VIP Oro')
            ->assertJsonPath('layout.tipo_escenario', 'frontal');
    }

    public function test_el_orden_en_el_mapa_se_fija_al_crear_y_se_edita_sin_recrear_la_zona(): void
    {
        $id = $this->actingAs($this->org)->postJson("/api/organizador/eventos/{$this->evento->id}/zonas", ['nombre' => 'Platea', 'precio_base' => 300, 'orden' => 3])
            ->assertCreated()->assertJsonPath('zona.orden', 3)->json('zona.id');
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['nombre' => 'Platea alta', 'orden' => 1])
            ->assertOk()->assertJsonPath('zona.nombre', 'Platea alta')->assertJsonPath('zona.orden', 1)->assertJsonPath('zona.id', $id);
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['orden' => -1])->assertStatus(422)->assertJsonValidationErrors('orden');
    }

    public function test_nombre_de_zona_unico_por_evento_pero_reutilizable_en_otro_evento(): void
    {
        $this->zona('General', 100)->assertCreated();
        $this->zona('General', 200)->assertStatus(422);

        $e2 = Evento::findOrFail($this->actingAs($this->org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $this->teatro->id, 'titulo' => 'Otro', 'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Concierto',
            'fecha_hora' => now()->addDays(20)->toDateTimeString(),
        ])->json('evento.id'));
        $this->zona('General', 999, '3x', $e2->id)->assertCreated(); // mismo recinto, otra zonificación y otro precio
    }

    public function test_la_misma_butaca_tiene_zonas_y_precios_distintos_en_cada_evento(): void
    {
        $this->configurarCompleto(300);
        $e2 = Evento::findOrFail($this->actingAs($this->org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $this->teatro->id, 'titulo' => 'Otro', 'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Concierto',
            'fecha_hora' => now()->addDays(20)->toDateTimeString(),
        ])->json('evento.id'));
        $z2 = $this->zona('Premium', 1000, '1x', $e2->id)->json('zona.id');
        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$e2->id}/zonas/asignacion", [
            'asignaciones' => [['zona_evento_id' => $z2, 'filas' => ['A']]],
        ])->assertOk();

        $a1 = Asiento::where('layout_id', $this->evento->layout_id)->where('codigo', 'A1')->value('id');
        $this->assertSame('General', AsientoEvento::where('evento_id', $this->evento->id)->where('asiento_id', $a1)->first()->zonaEvento->nombre);
        $this->assertSame('Premium', AsientoEvento::where('evento_id', $e2->id)->where('asiento_id', $a1)->first()->zonaEvento->nombre);
    }

    public function test_valida_campos_de_la_zona(): void
    {
        $this->zona('', 100)->assertStatus(422);
        $this->zona('X', -5)->assertStatus(422);
        $this->zona('X', 0)->assertStatus(422)->assertJsonValidationErrors('precio_base'); // la tarifa debe ser > 0 (paridad con el front)
        $this->actingAs($this->org)->postJson("/api/organizador/eventos/{$this->evento->id}/zonas", ['nombre' => 'X', 'nivel_proximidad' => '9x', 'precio_base' => 10])->assertStatus(422);
    }

    public function test_la_api_rechaza_tarifas_menores_o_iguales_a_cero_al_crear_y_al_editar(): void
    {
        foreach ([0, -1, '0.00', -0.01] as $precio) {
            $this->zona('Z'.md5((string) $precio), $precio)->assertStatus(422)->assertJsonValidationErrors('precio_base');
        }
        $this->assertSame(0, ZonaEvento::where('evento_id', $this->evento->id)->count()); // no quedó nada a medias

        $id = $this->zona('General', 100)->json('zona.id');
        foreach ([0, -5] as $precio) {
            $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['precio_base' => $precio])
                ->assertStatus(422)->assertJsonValidationErrors('precio_base');
        }
        $this->assertEquals(100, ZonaEvento::find($id)->precio_base); // la tarifa no cambió
        // Editar otros campos sin tocar la tarifa sigue permitido.
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['nombre' => 'Renombrada'])->assertOk();
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['precio_base' => 0.01])->assertOk(); // el mínimo válido
    }

    public function test_la_comision_por_zona_es_opcional_vale_cero_por_defecto_y_no_admite_negativos(): void
    {
        $sin = $this->zona('Sin comision', 100)->assertCreated();
        $sin->assertJsonPath('zona.comision_unitaria', 0);

        $con = $this->actingAs($this->org)->postJson("/api/organizador/eventos/{$this->evento->id}/zonas", [
            'nombre' => 'Con comision', 'precio_base' => 200, 'comision_unitaria' => 15.5,
        ])->assertCreated();
        $con->assertJsonPath('zona.comision_unitaria', 15.5);

        $this->actingAs($this->org)->postJson("/api/organizador/eventos/{$this->evento->id}/zonas", [
            'nombre' => 'Negativa', 'precio_base' => 200, 'comision_unitaria' => -1,
        ])->assertStatus(422)->assertJsonValidationErrors('comision_unitaria');

        $id = $con->json('zona.id');
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['comision_unitaria' => 0])->assertOk()->assertJsonPath('zona.comision_unitaria', 0);
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$id}", ['comision_unitaria' => -3])->assertStatus(422);

        $this->actingAs($this->org)->getJson("/api/organizador/eventos/{$this->evento->id}/configuracion")
            ->assertJsonPath('zonas.1.comision_unitaria', 0)->assertJsonPath('zonas.1.nombre', 'Con comision');
    }

    // ---------- Asignación de zonas sobre las butacas ----------

    public function test_asigna_por_filas_y_por_ids_y_permite_desasignar(): void
    {
        $z = ZonaEvento::findOrFail($this->zona('General', 100)->json('zona.id'));

        $this->asignarFilas($z->id, ['A', 'B'])->assertOk()->assertJsonPath('asientos_actualizados', 8);
        $this->assertSame(8, AsientoEvento::where('evento_id', $this->evento->id)->where('zona_evento_id', $z->id)->count());

        $idC1 = Asiento::where('layout_id', $this->evento->layout_id)->where('codigo', 'C1')->value('id');
        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}/zonas/asignacion", [
            'asignaciones' => [['zona_evento_id' => $z->id, 'asiento_ids' => [$idC1]]],
        ])->assertOk()->assertJsonPath('asientos_actualizados', 1);

        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}/zonas/asignacion", [
            'asignaciones' => [['zona_evento_id' => null, 'filas' => ['A']]],
        ])->assertOk();
        $this->assertSame(0, AsientoEvento::where('evento_id', $this->evento->id)->where('zona_evento_id', $z->id)
            ->whereIn('asiento_id', Asiento::where('layout_id', $this->evento->layout_id)->where('fila', 'A')->select('id'))->count());
    }

    public function test_rechaza_asignar_zona_de_otro_evento_o_asientos_ajenos_o_no_butacas(): void
    {
        $e2 = Evento::findOrFail($this->actingAs($this->org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $this->teatro->id, 'titulo' => 'Otro', 'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Concierto',
            'fecha_hora' => now()->addDays(20)->toDateTimeString(),
        ])->json('evento.id'));
        $zonaAjena = $this->zona('Ajena', 100, '2x', $e2->id)->json('zona.id');
        $this->asignarFilas($zonaAjena, ['A'])->assertStatus(422);                 // zona de otro evento

        $z = $this->zona('General', 100)->json('zona.id');
        $escenarioId = Asiento::where('layout_id', $this->evento->layout_id)->where('tipo', 'escenario')->value('id');
        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}/zonas/asignacion", [
            'asignaciones' => [['zona_evento_id' => $z, 'asiento_ids' => [$escenarioId]]],
        ])->assertStatus(422);                                                     // el escenario no es butaca

        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}/zonas/asignacion", [
            'asignaciones' => [['zona_evento_id' => $z, 'asiento_ids' => [999999]]],
        ])->assertStatus(422);                                                     // asiento inexistente
    }

    public function test_no_reasigna_butacas_reservadas_o_vendidas(): void
    {
        $z = $this->zona('General', 100)->json('zona.id');
        $a1 = Asiento::where('layout_id', $this->evento->layout_id)->where('codigo', 'A1')->value('id');
        AsientoEvento::where('evento_id', $this->evento->id)->where('asiento_id', $a1)->update(['estado' => 'vendido']);

        $this->asignarFilas($z, ['A'])->assertStatus(409);
    }

    // ---------- Publicación: ninguna butaca sin zona con precio > 0 ----------

    public function test_no_publica_un_evento_sin_zonas(): void
    {
        $this->publicar()->assertStatus(422)->assertJsonValidationErrors('publicacion');
        $this->assertSame('borrador', $this->evento->fresh()->estatus);
    }

    public function test_no_publica_si_hay_butacas_sin_zona(): void
    {
        $z = $this->zona('General', 300)->json('zona.id');
        $this->asignarFilas($z, ['A', 'B'])->assertOk(); // la fila C (4 butacas) queda sin zona

        $r = $this->publicar()->assertStatus(422);
        $r->assertJsonPath('detalle.asientos_sin_zona', 4);
        $this->assertSame('borrador', $this->evento->fresh()->estatus);
    }

    public function test_bloquea_la_publicacion_si_una_zona_con_butacas_no_tiene_tarifa(): void
    {
        $zA = $this->zona('Con precio', 300)->json('zona.id');
        // La API ya no permite una tarifa 0, pero la publicación se defiende igual si un registro así llegara a existir.
        $zB = ZonaEvento::create(['evento_id' => $this->evento->id, 'nombre' => 'Sin tarifa', 'precio_base' => 0])->id;
        $this->asignarFilas($zA, ['A', 'B'])->assertOk();
        $this->asignarFilas($zB, ['C'])->assertOk();

        $r = $this->publicar()->assertStatus(422);
        $r->assertJsonPath('detalle.zonas_sin_precio.0', 'Sin tarifa');
        $this->assertSame('borrador', $this->evento->fresh()->estatus);

        // Al fijar la tarifa, se puede publicar.
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$zB}", ['precio_base' => 150])->assertOk();
        $this->publicar()->assertOk()->assertJsonPath('evento.estatus', 'activo');
    }

    public function test_una_zona_sin_butacas_y_sin_precio_no_bloquea_la_publicacion(): void
    {
        $this->configurarCompleto();
        ZonaEvento::create(['evento_id' => $this->evento->id, 'nombre' => 'Reserva futura', 'precio_base' => 0]); // sin butacas: nada que vender gratis

        $this->publicar()->assertOk();
    }

    public function test_publica_correctamente_cuando_todo_esta_configurado(): void
    {
        $this->configurarCompleto(300);

        $this->publicar()->assertOk()->assertJsonPath('evento.estatus', 'activo');
        $this->assertSame('activo', $this->evento->fresh()->estatus);
    }

    public function test_el_cambio_rapido_de_estatus_y_la_edicion_completa_no_esquivan_la_regla(): void
    {
        $this->actingAs($this->org)->patchJson("/api/organizador/eventos/{$this->evento->id}/estatus", ['estatus' => 'activo'])
            ->assertStatus(422);

        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}", [
            'teatro_id' => $this->teatro->id, 'titulo' => 'Concierto', 'categoria' => 'Concierto',
            'fecha_hora' => now()->addDays(10)->toDateTimeString(), 'estatus' => 'activo',
        ])->assertStatus(422);
        $this->assertSame('borrador', $this->evento->fresh()->estatus);

        $this->configurarCompleto();
        $this->actingAs($this->org)->patchJson("/api/organizador/eventos/{$this->evento->id}/estatus", ['estatus' => 'activo'])->assertOk();
    }

    // ---------- Evento ya publicado: no se reintroducen butacas gratis ----------

    public function test_en_un_evento_activo_no_se_puede_bajar_una_tarifa_a_cero_ni_crear_zonas_gratis(): void
    {
        $z = $this->configurarCompleto(300);
        $this->publicar()->assertOk();

        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$z->id}", ['precio_base' => 0])->assertStatus(422);
        $this->actingAs($this->org)->putJson("/api/organizador/zonas-evento/{$z->id}", ['precio_base' => 450])->assertOk();
        $this->zona('Gratis', 0)->assertStatus(422);
    }

    public function test_no_asigna_butacas_a_una_zona_sin_tarifa_en_un_evento_activo(): void
    {
        $this->configurarCompleto(300);
        $this->publicar()->assertOk();
        // Sin tarifa solo es posible en borrador: aquí se fuerza el estado para probar la guarda de asignación.
        $cero = ZonaEvento::create(['evento_id' => $this->evento->id, 'nombre' => 'Cero', 'precio_base' => 0]);

        $this->asignarFilas($cero->id, ['A'])->assertStatus(422);
    }

    public function test_no_elimina_una_zona_con_ventas_pero_si_una_sin_historial(): void
    {
        $z = $this->configurarCompleto(300);
        $libre = ZonaEvento::findOrFail($this->zona('Libre', 50)->json('zona.id'));

        $venta = Venta::create(['usuario_id' => User::factory()->create()->id, 'evento_id' => $this->evento->id,
            'monto_neto' => 300, 'total_comisiones' => 10, 'monto_total' => 310, 'estatus_pago' => 'pagado']);
        $seat = AsientoEvento::where('evento_id', $this->evento->id)->first();
        DetalleVenta::create(['venta_id' => $venta->id, 'evento_id' => $this->evento->id, 'boleto_evento_id' => null,
            'asiento_evento_id' => $seat->id, 'zona_evento_id' => $z->id, 'zona_nombre' => 'General', 'precio_unitario' => 300,
            'cantidad' => 1, 'subtotal' => 300]);

        $this->actingAs($this->org)->deleteJson("/api/organizador/zonas-evento/{$z->id}")->assertStatus(409);
        $this->actingAs($this->org)->deleteJson("/api/organizador/zonas-evento/{$libre->id}")->assertOk();
        $this->assertNull(ZonaEvento::find($libre->id));
    }

    // ---------- Mapa público del evento (compra y taquilla) ----------

    public function test_el_mapa_publico_expone_las_zonas_del_evento_y_marca_no_vendibles_las_butacas_sin_zona(): void
    {
        $z = $this->configurarCompleto(300);
        $this->publicar()->assertOk();

        // Se desasigna una butaca en el evento activo: queda no vendible.
        $c4 = Asiento::where('layout_id', $this->evento->layout_id)->where('codigo', 'C4')->value('id');
        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$this->evento->id}/zonas/asignacion", [
            'asignaciones' => [['zona_evento_id' => null, 'asiento_ids' => [$c4]]],
        ])->assertOk();

        $res = $this->getJson("/api/eventos/{$this->evento->id}/mapa")->assertOk();
        $res->assertJsonPath('zonas.0.nombre_zona', 'General')->assertJsonPath('zonas.0.precio_base', 300)
            ->assertJsonPath('teatro.columnas', 4)->assertJsonPath('teatro.tipo_escenario', 'frontal');

        $asientos = collect($res->json('asientos'));
        $a1 = $asientos->firstWhere('etiqueta', 'A1');
        $this->assertSame('disponible', $a1['estatus']);
        $this->assertArrayNotHasKey('zona_teatro_id', $a1);    // el contrato ya no arrastra el nombre heredado
        $this->assertSame($z->id, $a1['zona_evento_id']);
        $this->assertEquals(300, $a1['precio_base']);
        $this->assertSame('no_disponible', $asientos->firstWhere('etiqueta', 'C4')['estatus']);
        $this->assertTrue($asientos->where('tipo', 'escenario')->every(fn ($a) => $a['es_pasillo'] === true));
    }

    public function test_el_mapa_no_mezcla_versiones_del_layout(): void
    {
        $this->configurarCompleto();
        $this->publicar()->assertOk();
        $v1 = $this->teatro->layout_activo_id;

        // El recinto publica una versión 2 distinta; el evento sigue mostrando la suya (v1).
        $v2 = $this->actingAs($this->org)->postJson("/api/organizador/teatros/{$this->teatro->id}/layouts", [
            'modo' => 'generar', 'tipo_escenario' => 'centro', 'filas' => 9, 'asientos_por_fila' => 12,
        ])->json('layout.id');
        $this->actingAs($this->org)->postJson("/api/organizador/layouts/{$v2}/publicar")->assertOk();

        $res = $this->getJson("/api/eventos/{$this->evento->id}/mapa")->assertOk();
        $this->assertCount(16, $res->json('asientos'));          // 4 × 4 celdas de la v1, no las 108 de la v2
        $this->assertSame($v1, $this->evento->fresh()->layout_id);
    }

    public function test_el_listado_de_eventos_incluye_el_resumen_comercial(): void
    {
        $z = $this->zona('General', 300)->json('zona.id');
        $this->asignarFilas($z, ['A', 'B'])->assertOk(); // 8 de 12 butacas

        $this->actingAs($this->org)->getJson('/api/organizador/eventos')->assertOk()
            ->assertJsonPath('0.resumen.zonas', 1)
            ->assertJsonPath('0.resumen.butacas', 12)
            ->assertJsonPath('0.resumen.butacas_sin_zona', 4)
            ->assertJsonPath('0.resumen.layout_version', 1);
    }

    // ---------- Permisos y aislamiento ----------

    public function test_solo_el_dueno_o_admin_configura_el_evento(): void
    {
        $url = "/api/organizador/eventos/{$this->evento->id}";
        $ajeno = User::factory()->organizador()->create();

        $this->actingAs($ajeno)->getJson("{$url}/configuracion")->assertNotFound();
        $this->actingAs($ajeno)->postJson("{$url}/zonas", ['nombre' => 'X', 'precio_base' => 1])->assertNotFound();
        $this->actingAs($ajeno)->postJson("{$url}/publicar")->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson("{$url}/configuracion")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->getJson("{$url}/configuracion")->assertOk();

        $zona = $this->zona('General', 100)->json('zona.id');
        $this->actingAs($ajeno)->putJson("/api/organizador/zonas-evento/{$zona}", ['precio_base' => 1])->assertNotFound();
        $this->actingAs($ajeno)->deleteJson("/api/organizador/zonas-evento/{$zona}")->assertNotFound();
    }

    // ---------- El layout fijado por un evento ya no se destruye por caminos heredados ----------

    public function test_editar_el_recinto_solo_cambia_datos_generales_y_nunca_toca_el_plano_fijado(): void
    {
        $antes = Asiento::where('layout_id', $this->evento->layout_id)->count();

        // Renombrar y cambiar ubicación está permitido; el plano y el inventario del evento no se tocan.
        $this->actingAs($this->org)->putJson("/api/organizador/teatros/{$this->teatro->id}", [
            'nombre' => 'Foro Renombrado', 'ubicacion' => 'Monterrey', 'capacidad_total' => 100,
        ])->assertOk();
        $this->assertSame('Foro Renombrado', $this->teatro->fresh()->nombre);
        $this->assertSame($antes, Asiento::where('layout_id', $this->evento->layout_id)->count());
        $this->assertSame(12, AsientoEvento::where('evento_id', $this->evento->id)->count());

        // El aforo no puede quedar por debajo de las butacas del plano activo (12).
        $this->actingAs($this->org)->putJson("/api/organizador/teatros/{$this->teatro->id}", [
            'nombre' => 'Foro Renombrado', 'ubicacion' => 'Monterrey', 'capacidad_total' => 11,
        ])->assertStatus(422);
        $this->assertSame(100, (int) $this->teatro->fresh()->capacidad_total);

        // La geometría ya no se puede mandar por aquí: se ignora, sin regenerar nada.
        $this->actingAs($this->org)->putJson("/api/organizador/teatros/{$this->teatro->id}", [
            'nombre' => 'Foro Renombrado', 'ubicacion' => 'Monterrey', 'capacidad_total' => 100, 'filas_totales' => 20, 'asientos_por_fila' => 30,
        ])->assertOk();
        $this->assertSame($antes, Asiento::where('layout_id', $this->evento->layout_id)->count());
    }
}
