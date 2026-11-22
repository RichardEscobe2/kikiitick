<?php

namespace Tests\Feature;

use App\Models\DetalleVenta;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use App\Services\EventoComercialService;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** POS acotado a la taquilla activa y a su organizador (R-02), comisión 0 % en taquilla (R-01) y contexto de caja. */
class PosAlcanceTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private array $r;          // evento vendible del organizador A (comisión 10, zona +5)

    private User $orgA;

    private Taquilla $caja;

    private User $cajero;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->r = $this->crearEventoVendible(2, 3, 300, 10);
        $this->orgA = $this->r['organizador'];
        app(EventoComercialService::class)->actualizarZona($this->r['zona'], ['comision_unitaria' => 5]);
        $this->caja = Taquilla::create(['teatro_id' => $this->r['teatro']->id, 'nombre' => 'Caja 1', 'activa' => true]);
        $this->cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $this->orgA->id, 'taquilla_id' => $this->caja->id]);
    }

    private function vender(User $u, ?array $r = null, ?array $ids = null, string $metodo = 'efectivo')
    {
        $r ??= $this->r;

        return $this->actingAs($u)->postJson('/api/boletos/comprar-pos', [
            'evento_id' => $r['evento']->id, 'asiento_ids' => $ids ?? [$r['asientoIds'][0]], 'metodo_pago' => $metodo, 'cliente_email' => 'c@e.com',
        ]);
    }

    // ───────── R-01: 0 % de comisión en taquilla ─────────

    public function test_la_venta_en_taquilla_no_cobra_comision_ni_la_del_evento_ni_la_de_la_zona(): void
    {
        $this->vender($this->cajero, null, array_slice($this->r['asientoIds'], 0, 2))->assertCreated()
            ->assertJsonPath('total', 600)->assertJsonPath('monto_neto', 600)->assertJsonPath('total_comisiones', 0);

        $venta = Venta::firstOrFail();
        $this->assertEquals([600, 0, 600], [(float) $venta->monto_neto, (float) $venta->total_comisiones, (float) $venta->monto_total]);
        foreach (DetalleVenta::where('venta_id', $venta->id)->get() as $l) {
            $this->assertEquals(0, (float) $l->comision_unitaria);
            $this->assertEquals(300, (float) $l->precio_unitario);
        }
    }

    public function test_la_venta_en_linea_sigue_cobrando_la_comision_pactada(): void
    {
        $cliente = User::factory()->create();
        $this->mock(MercadoPagoService::class, function ($m) {
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('crearPreferencia')->andReturn(['id' => 'p', 'init_point' => 'https://mp.test']);
        });
        $this->actingAs($cliente)->postJson('/api/boletos/reservar', ['evento_id' => $this->r['evento']->id, 'asiento_ids' => [$this->r['asientoIds'][0]]])->assertOk();
        $this->actingAs($cliente)->postJson('/api/boletos/comprar', ['evento_id' => $this->r['evento']->id, 'asiento_ids' => [$this->r['asientoIds'][0]], 'metodo_pago' => 'tarjeta']);

        $this->assertEquals(15, (float) Venta::firstOrFail()->total_comisiones, '10 del evento + 5 de la zona');
    }

    // ───────── Alcance del cajero ─────────

    public function test_el_cajero_vende_los_eventos_de_su_organizador(): void
    {
        $this->vender($this->cajero)->assertCreated();
        $this->assertSame($this->caja->id, Venta::firstOrFail()->taquilla_id);
    }

    public function test_el_cajero_no_vende_eventos_de_otro_organizador(): void
    {
        $otro = $this->crearEventoVendible(1, 3, 100, 0);

        $this->vender($this->cajero, $otro)->assertForbidden();
        $this->assertSame(0, Venta::count());
    }

    public function test_el_cajero_sin_organizador_o_sin_taquilla_activa_no_vende(): void
    {
        $this->vender(User::factory()->vendedor()->create())->assertForbidden();
        $sinTaquilla = User::factory()->vendedor()->create(['organizador_padre_id' => $this->orgA->id]);
        $this->vender($sinTaquilla)->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'taquilla'));

        $this->caja->update(['activa' => false]);
        $this->vender($this->cajero)->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'inactiva'));
        $this->assertSame(0, Venta::count());
    }

    public function test_organizador_vende_solo_lo_suyo_y_admin_todo(): void
    {
        $otro = $this->crearEventoVendible(1, 3, 100, 0);
        $this->vender($this->orgA, $otro)->assertForbidden();
        $this->vender($this->orgA)->assertCreated();
        $this->vender(User::factory()->admin()->create(), $otro)->assertCreated();
    }

    public function test_cliente_y_personal_de_acceso_no_pueden_vender(): void
    {
        $this->vender(User::factory()->create())->assertForbidden();
        $this->vender(User::factory()->acceso()->create(['organizador_padre_id' => $this->orgA->id]))->assertForbidden();
    }

    // ───────── GET /api/pos/contexto ─────────

    public function test_contexto_del_cajero_lista_taquilla_recinto_y_eventos_de_su_organizador(): void
    {
        $segundo = $this->crearEventoVendible(1, 4, 150, 0, $this->orgA, 'Balcon'); // otro recinto del mismo organizador
        $ajeno = $this->crearEventoVendible(1, 3, 100, 0);

        $r = $this->actingAs($this->cajero)->getJson('/api/pos/contexto')->assertOk();

        $r->assertJsonPath('taquilla.id', $this->caja->id)->assertJsonPath('taquilla.activa', true)
            ->assertJsonPath('taquilla.recinto.id', $this->r['teatro']->id)->assertJsonPath('organizador_id', $this->orgA->id);
        $ids = collect($r->json('eventos'))->pluck('id');
        $this->assertEqualsCanonicalizing([$this->r['evento']->id, $segundo['evento']->id], $ids->all());
        $this->assertNotContains($ajeno['evento']->id, $ids->all());

        $propio = collect($r->json('eventos'))->firstWhere('id', $this->r['evento']->id);
        $this->assertTrue($propio['en_recinto_de_taquilla']);
        $this->assertSame(6, $propio['disponibles']);
        $this->assertEquals(300, $propio['precio_desde']);
        $this->assertFalse(collect($r->json('eventos'))->firstWhere('id', $segundo['evento']->id)['en_recinto_de_taquilla']);
    }

    public function test_contexto_omite_eventos_inactivos_o_pasados(): void
    {
        $borrador = $this->crearEventoVendible(1, 3, 100, 0, $this->orgA, 'Otro');
        $borrador['evento']->update(['estatus' => 'borrador']);
        $pasado = $this->crearEventoVendible(1, 3, 100, 0, $this->orgA, 'Viejo');
        $pasado['evento']->update(['fecha_hora' => now()->subDays(3)]);

        $ids = collect($this->actingAs($this->cajero)->getJson('/api/pos/contexto')->json('eventos'))->pluck('id')->all();
        $this->assertSame([$this->r['evento']->id], $ids);
    }

    public function test_contexto_del_organizador_y_del_admin(): void
    {
        $ajeno = $this->crearEventoVendible(1, 3, 100, 0);

        $r = $this->actingAs($this->orgA)->getJson('/api/pos/contexto')->assertOk()->assertJsonPath('taquilla', null);
        $this->assertSame([$this->r['evento']->id], collect($r->json('eventos'))->pluck('id')->all());

        $admin = $this->actingAs(User::factory()->admin()->create())->getJson('/api/pos/contexto')->assertOk();
        $this->assertCount(2, $admin->json('eventos'));
        $this->assertContains($ajeno['evento']->id, collect($admin->json('eventos'))->pluck('id')->all());
    }

    public function test_contexto_prohibido_para_cliente_acceso_y_cajero_sin_organizador(): void
    {
        $this->getJson('/api/pos/contexto')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/pos/contexto')->assertForbidden();
        $this->actingAs(User::factory()->acceso()->create())->getJson('/api/pos/contexto')->assertForbidden();
        $this->actingAs(User::factory()->vendedor()->create())->getJson('/api/pos/contexto')->assertForbidden();
    }
}
