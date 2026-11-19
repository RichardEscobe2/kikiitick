<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use App\Models\User;
use App\Services\LayoutRecintoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** Wizard de evento: catálogos, límite de boletos por orden (R-06), apertura de puertas, checklist y clonar plano. */
class EventoConfiguracionTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private function org(): User
    {
        return User::factory()->organizador()->conSuscripcion(12)->create();
    }

    private function recinto(User $org): Teatro
    {
        $t = Teatro::create(['usuario_id' => $org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 12]);
        app(LayoutRecintoService::class)->crearInicial($t, ['tipo' => 'frontal', 'filas' => 3, 'asientos_por_fila' => 4]);

        return $t->fresh();
    }

    private function crear(User $org, Teatro $t, array $extra = [])
    {
        return $this->actingAs($org)->postJson('/api/organizador/eventos', array_merge([
            'teatro_id' => $t->id, 'titulo' => 'Torneo', 'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Deportes',
            'fecha_hora' => now()->addDays(10)->toDateTimeString(),
        ], $extra));
    }

    // ───────── Catálogos ─────────

    public function test_catalogos_publicos_con_categorias_regimenes_usos_y_limites(): void
    {
        $r = $this->getJson('/api/catalogos')->assertOk();

        $this->assertContains(['valor' => 'StandUp', 'etiqueta' => 'Stand Up'], $r->json('categorias'));
        $this->assertContains(['clave' => '605', 'descripcion' => 'Sueldos y Salarios e Ingresos Asimilados a Salarios'], $r->json('regimenes_fiscales'));
        $this->assertContains('G03', array_column($r->json('usos_cfdi'), 'clave'));
        $r->assertJsonPath('metodos_pago_online', ['tarjeta', 'oxxo'])
            ->assertJsonPath('limites.max_boletos_por_orden', 7)->assertJsonPath('limites.minutos_reserva', 5);
    }

    public function test_la_categoria_del_evento_debe_ser_del_catalogo(): void
    {
        $org = $this->org();
        $t = $this->recinto($org);

        $this->crear($org, $t, ['categoria' => 'Magia'])->assertStatus(422)->assertJsonValidationErrors('categoria');
        $this->crear($org, $t, ['categoria' => 'StandUp'])->assertCreated();   // valor que envía el wizard actual
        $this->crear($org, $t, ['categoria' => 'Festival'])->assertCreated();
    }

    // ───────── Campos del evento ─────────

    public function test_el_evento_acepta_apertura_de_puertas_y_limite_por_orden_y_por_defecto_es_7(): void
    {
        $org = $this->org();
        $t = $this->recinto($org);

        $e = Evento::findOrFail($this->crear($org, $t)->assertCreated()->json('evento.id'));
        $this->assertSame([null, 7], [$e->apertura_puertas_minutos, (int) $e->max_boletos_por_orden]);

        $e2 = Evento::findOrFail($this->crear($org, $t, ['apertura_puertas_minutos' => 90, 'max_boletos_por_orden' => 4])->assertCreated()->json('evento.id'));
        $this->assertSame([90, 4], [(int) $e2->apertura_puertas_minutos, (int) $e2->max_boletos_por_orden]);
    }

    public function test_limite_por_orden_tiene_tope_duro_de_7_y_apertura_acotada(): void
    {
        $org = $this->org();
        $t = $this->recinto($org);

        $this->crear($org, $t, ['max_boletos_por_orden' => 8])->assertStatus(422)->assertJsonValidationErrors('max_boletos_por_orden');
        $this->crear($org, $t, ['max_boletos_por_orden' => 0])->assertStatus(422)->assertJsonValidationErrors('max_boletos_por_orden');
        $this->crear($org, $t, ['apertura_puertas_minutos' => -1])->assertStatus(422)->assertJsonValidationErrors('apertura_puertas_minutos');
        $this->crear($org, $t, ['apertura_puertas_minutos' => 721])->assertStatus(422)->assertJsonValidationErrors('apertura_puertas_minutos');
    }

    public function test_editar_el_evento_puede_cambiar_ambos_campos(): void
    {
        $org = $this->org();
        $t = $this->recinto($org);
        $id = $this->crear($org, $t)->json('evento.id');

        $this->actingAs($org)->putJson("/api/organizador/eventos/{$id}", [
            'teatro_id' => $t->id, 'titulo' => 'Torneo', 'categoria' => 'Deportes', 'fecha_hora' => now()->addDays(10)->toDateTimeString(),
            'estatus' => 'borrador', 'apertura_puertas_minutos' => 60, 'max_boletos_por_orden' => 5,
        ])->assertOk();
        $this->assertSame([60, 5], [(int) Evento::find($id)->apertura_puertas_minutos, (int) Evento::find($id)->max_boletos_por_orden]);
    }

    public function test_el_limite_del_evento_se_aplica_al_reservar_y_al_comprar(): void
    {
        $r = $this->crearEventoVendible(1, 5);
        $r['evento']->update(['max_boletos_por_orden' => 2]);
        $cliente = User::factory()->create();
        $ids = $r['asientoIds'];

        $this->actingAs($cliente)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => array_slice($ids, 0, 3)])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '2'));
        $this->actingAs($cliente)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => array_slice($ids, 0, 2)])->assertOk();
    }

    public function test_el_mapa_publico_expone_limite_por_orden_y_apertura_de_puertas(): void
    {
        $r = $this->crearEventoVendible(1, 3);
        $r['evento']->update(['max_boletos_por_orden' => 4, 'apertura_puertas_minutos' => 90]);

        $this->getJson("/api/eventos/{$r['evento']->id}/mapa")->assertOk()
            ->assertJsonPath('evento.max_boletos_por_orden', 4)->assertJsonPath('evento.apertura_puertas_minutos', 90);
    }

    // ───────── Checklist de publicación ─────────

    public function test_checklist_marca_cada_requisito_con_su_detalle(): void
    {
        $org = $this->org();
        $t = $this->recinto($org);
        $id = $this->crear($org, $t)->json('evento.id');

        $r = $this->actingAs($org)->getJson("/api/organizador/eventos/{$id}/checklist")->assertOk();
        $porClave = collect($r->json('items'))->keyBy('clave');

        $r->assertJsonPath('publicable', false);
        $this->assertTrue($porClave['plano_publicado']['ok']);
        $this->assertTrue($porClave['butacas']['ok']);
        $this->assertFalse($porClave['zonas']['ok']);
        $this->assertFalse($porClave['butacas_con_zona']['ok']);
        $this->assertStringContainsString('12', $porClave['butacas_con_zona']['detalle']);
        $this->assertTrue($porClave['tarifas']['ok'], 'sin zonas no hay zonas sin precio');
    }

    public function test_checklist_publicable_cuando_todo_esta_completo(): void
    {
        $r = $this->crearEventoVendible(1, 3);
        $this->actingAs($r['organizador'])->getJson("/api/organizador/eventos/{$r['evento']->id}/checklist")->assertOk()
            ->assertJsonPath('publicable', true)->assertJson(fn ($j) => $j->has('items', 5)->etc());
    }

    public function test_checklist_solo_para_el_dueno_o_admin(): void
    {
        $org = $this->org();
        $id = $this->crear($org, $this->recinto($org))->json('evento.id');

        $this->actingAs($this->org())->getJson("/api/organizador/eventos/{$id}/checklist")->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson("/api/organizador/eventos/{$id}/checklist")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->getJson("/api/organizador/eventos/{$id}/checklist")->assertOk();
    }

    // ───────── Clonar plano ─────────

    public function test_clonar_crea_un_borrador_con_la_version_siguiente_y_no_toca_el_publicado(): void
    {
        $org = $this->org();
        $t = $this->recinto($org);
        $origen = LayoutRecinto::findOrFail($t->layout_activo_id);

        $r = $this->actingAs($org)->postJson("/api/organizador/layouts/{$origen->id}/clonar")->assertCreated()
            ->assertJsonPath('layout.estado', 'borrador')->assertJsonPath('layout.version', $origen->version + 1);

        $this->assertSame('publicado', $origen->fresh()->estado);
        $this->assertSame($origen->id, $t->fresh()->layout_activo_id);
        $this->assertSame(LayoutRecinto::where('teatro_id', $t->id)->count(), 2);
        $this->assertNotNull($r->json('layout.id'));
    }

    public function test_clonar_respeta_la_propiedad(): void
    {
        $org = $this->org();
        $t = $this->recinto($org);
        $id = $t->layout_activo_id;

        $this->actingAs($this->org())->postJson("/api/organizador/layouts/{$id}/clonar")->assertForbidden();
        $this->actingAs($org)->postJson('/api/organizador/layouts/999999/clonar')->assertNotFound();
    }
}
