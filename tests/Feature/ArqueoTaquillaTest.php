<?php

namespace Tests\Feature;

use App\Models\AuditoriaEvento;
use App\Models\CorteTaquilla;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** RF-30 / RF-31 / RN-29 · «Mis ventas de hoy» del cajero y cortes de caja inmutables del organizador. */
class ArqueoTaquillaTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private array $r;

    private User $org;

    private Taquilla $caja;

    private User $cajero;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->r = $this->crearEventoVendible(2, 5, 300, 10);
        $this->org = $this->r['organizador'];
        $this->caja = Taquilla::create(['teatro_id' => $this->r['teatro']->id, 'nombre' => 'Caja 1', 'activa' => true]);
        $this->cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $this->org->id, 'taquilla_id' => $this->caja->id]);
    }

    private function vender(User $u, array $ids, string $metodo)
    {
        return $this->actingAs($u)->postJson('/api/boletos/comprar-pos', ['evento_id' => $this->r['evento']->id, 'asiento_ids' => $ids, 'metodo_pago' => $metodo, 'cliente_email' => 'c@e.com'])->assertCreated();
    }

    /** 2 boletos en efectivo (600) y 1 con terminal (300) del cajero base. */
    private function jornada(): void
    {
        $a = $this->r['asientoIds'];
        $this->vender($this->cajero, [$a[0], $a[1]], 'efectivo');
        $this->vender($this->cajero, [$a[2]], 'tarjeta_fisica');
    }

    private function cierre(array $extra = [])
    {
        return $this->actingAs($this->org)->postJson('/api/organizador/cortes-taquilla', array_merge(['fecha' => today()->toDateString(), 'taquilla_id' => $this->caja->id, 'vendedor_id' => $this->cajero->id, 'efectivo_contado' => 600], $extra));
    }

    // ───────── RF-30 · Mis ventas de hoy ─────────

    public function test_el_cajero_ve_solo_lo_suyo_y_el_total_cuadra(): void
    {
        $this->jornada();
        $otro = User::factory()->vendedor()->create(['organizador_padre_id' => $this->org->id, 'taquilla_id' => $this->caja->id]);
        $this->vender($otro, [$this->r['asientoIds'][3]], 'efectivo');

        $r = $this->actingAs($this->cajero)->getJson('/api/pos/mis-ventas-hoy')->assertOk();
        $this->assertEquals([900.0, 600.0, 300.0, 3, 2], [$r->json('total'), $r->json('efectivo'), $r->json('tarjeta'), $r->json('boletos'), $r->json('ordenes')]);
        $this->assertTrue($r->json('cuadra'));
        $this->assertCount(2, $r->json('ventas'));
        $this->assertSame(today()->toDateString(), $r->json('fecha'));
    }

    public function test_mis_ventas_hoy_ignora_parametros_de_usuario_y_solo_cuenta_el_dia_natural_y_lo_pagado(): void
    {
        $this->jornada();
        Venta::query()->where('metodo_pago', 'tarjeta_fisica')->update(['fecha_venta' => now()->subDays(2)]);   // otro día
        $this->actingAs($this->cajero)->getJson('/api/pos/mis-ventas-hoy?usuario_id=999&vendedor_id=999&taquilla_id=999')->assertOk()
            ->assertJsonPath('total', 600)->assertJsonPath('tarjeta', 0);
        Venta::query()->update(['estatus_pago' => 'cancelado']);
        $this->actingAs($this->cajero)->getJson('/api/pos/mis-ventas-hoy')->assertJsonPath('total', 0)->assertJsonPath('ordenes', 0);
    }

    public function test_mis_ventas_hoy_es_solo_del_cajero_y_no_hay_rutas_de_edicion(): void
    {
        $this->actingAs($this->org)->getJson('/api/pos/mis-ventas-hoy')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/pos/mis-ventas-hoy')->assertForbidden();
        $this->actingAs($this->cajero)->putJson('/api/pos/mis-ventas-hoy', [])->assertStatus(405);
        $this->actingAs($this->cajero)->deleteJson('/api/pos/mis-ventas-hoy')->assertStatus(405);
    }

    // ───────── RF-31 · Cortes ─────────

    public function test_el_consolidado_agrupa_por_taquilla_y_cajero_y_suma_lo_mismo_que_los_cajeros(): void
    {
        $this->jornada();
        $otro = User::factory()->vendedor()->create(['organizador_padre_id' => $this->org->id, 'taquilla_id' => $this->caja->id]);
        $this->vender($otro, [$this->r['asientoIds'][3]], 'efectivo');

        $r = $this->actingAs($this->org)->getJson('/api/organizador/cortes-taquilla')->assertOk();
        $caja = $r->json('dia.taquillas.0');
        $this->assertSame('Caja 1', $caja['nombre']);
        $this->assertCount(2, $caja['cajeros']);
        $this->assertEquals(array_sum(array_column($caja['cajeros'], 'total')), $caja['totales']['total']);
        $this->assertEquals([1200.0, 900.0, 300.0, 4], [$r->json('dia.totales.total'), $r->json('dia.totales.efectivo'), $r->json('dia.totales.tarjeta'), $r->json('dia.totales.boletos')]);
        $this->assertNull($caja['cajeros'][0]['corte']);
    }

    public function test_cerrar_corte_calcula_la_diferencia_y_es_inmutable(): void
    {
        $this->jornada();

        $r = $this->cierre(['efectivo_contado' => 550, 'observaciones' => 'Faltaron 50'])->assertCreated();
        $this->assertEquals([600.0, 300.0, 900.0, -50.0, 3, 2], [$r->json('corte.efectivo_sistema'), $r->json('corte.tarjeta_sistema'), $r->json('corte.total_sistema'), $r->json('corte.diferencia'), $r->json('corte.boletos'), $r->json('corte.ventas')]);

        $this->cierre(['efectivo_contado' => 600])->assertStatus(409);   // una caja, un corte por día
        // No existen PUT ni DELETE sobre un corte (la API es append-only).
        $this->assertContains($this->actingAs($this->org)->putJson('/api/organizador/cortes-taquilla/1', [])->status(), [404, 405]);
        $this->assertContains($this->actingAs($this->org)->deleteJson('/api/organizador/cortes-taquilla/1')->status(), [404, 405]);
        $corte = CorteTaquilla::firstOrFail();
        $this->expectException(LogicException::class);
        $corte->update(['efectivo_contado' => 1]);
    }

    public function test_un_corte_cerrado_no_se_puede_borrar_y_aparece_en_consolidado_e_historial(): void
    {
        $this->jornada();
        $this->cierre()->assertCreated()->assertJsonPath('corte.diferencia', 0);

        $r = $this->actingAs($this->org)->getJson('/api/organizador/cortes-taquilla')->assertOk();
        $this->assertSame(0.0, (float) $r->json('dia.taquillas.0.cajeros.0.corte.diferencia'));
        $this->assertSame(1, $r->json('historial.total'));
        $this->assertSame('Caja 1', $r->json('historial.data.0.taquilla'));
        try {
            CorteTaquilla::firstOrFail()->delete();
            $this->fail('Debió impedir el borrado');
        } catch (LogicException) {
            $this->assertSame(1, CorteTaquilla::count());
        }
    }

    public function test_el_servidor_recalcula_lo_esperado_e_ignora_importes_del_cliente(): void
    {
        $this->jornada();
        $r = $this->cierre(['efectivo_sistema' => 99999, 'total_sistema' => 1, 'diferencia' => 12345, 'efectivo_contado' => 700])->assertCreated();
        $this->assertEquals([600.0, 100.0], [$r->json('corte.efectivo_sistema'), $r->json('corte.diferencia')]);
    }

    public function test_validaciones_del_cierre(): void
    {
        $this->jornada();
        $this->cierre(['efectivo_contado' => -1])->assertStatus(422)->assertJsonValidationErrors('efectivo_contado');
        $this->cierre(['efectivo_contado' => null])->assertStatus(422);
        $this->cierre(['fecha' => today()->addDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('fecha');
        $this->cierre(['observaciones' => str_repeat('x', 501)])->assertStatus(422)->assertJsonValidationErrors('observaciones');
        $this->cierre(['fecha' => today()->subDays(3)->toDateString()])->assertStatus(422);   // sin ventas ese día
        $this->assertSame(0, CorteTaquilla::count());
    }

    // ───────── S-03 · propiedad y roles ─────────

    public function test_admin_y_cajero_reciben_403_y_un_organizador_ajeno_404(): void
    {
        $this->jornada();
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/organizador/cortes-taquilla')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->postJson('/api/organizador/cortes-taquilla', [])->assertForbidden();
        $this->actingAs($this->cajero)->getJson('/api/organizador/cortes-taquilla')->assertForbidden();
        $this->actingAs($this->cajero)->postJson('/api/organizador/cortes-taquilla', [])->assertForbidden();

        $ajeno = User::factory()->organizador()->create();
        $this->actingAs($ajeno)->postJson('/api/organizador/cortes-taquilla', ['fecha' => today()->toDateString(), 'taquilla_id' => $this->caja->id, 'vendedor_id' => $this->cajero->id, 'efectivo_contado' => 1])->assertNotFound();
        $this->actingAs($ajeno)->getJson('/api/organizador/cortes-taquilla')->assertOk()->assertJsonPath('dia.taquillas', [])->assertJsonPath('historial.total', 0);
    }

    public function test_el_cierre_queda_en_la_bitacora_de_auditoria(): void
    {
        $this->jornada();
        $this->cierre(['efectivo_contado' => 600])->assertCreated();
        $this->assertTrue(AuditoriaEvento::where('accion', 'Corte de caja cerrado')->where('entidad_tipo', 'corte_taquilla')->where('usuario_id', $this->org->id)->exists());
    }

    public function test_sin_sesion_responde_401(): void
    {
        $this->getJson('/api/pos/mis-ventas-hoy')->assertUnauthorized();
        $this->getJson('/api/organizador/cortes-taquilla')->assertUnauthorized();
        $this->postJson('/api/organizador/cortes-taquilla', [])->assertUnauthorized();
    }
}
