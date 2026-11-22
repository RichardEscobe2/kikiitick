<?php

namespace Tests\Feature;

use App\Models\AsientoEvento;
use App\Models\User;
use App\Models\Venta;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** RF-21 · F2-03: el servidor informa la reserva vigente del usuario (fuente de verdad del banner global). */
class ReservaActivaTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    public function test_un_invitado_recibe_401(): void
    {
        $this->getJson('/api/boletos/reserva-activa')->assertUnauthorized();
    }

    public function test_sin_reserva_devuelve_data_null(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/boletos/reserva-activa')
            ->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_con_reserva_vigente_devuelve_evento_asientos_y_segundos_restantes(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        app(CompraService::class)->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1]]);

        $r = $this->actingAs($cliente)->getJson('/api/boletos/reserva-activa')->assertOk()->json('data');

        $this->assertSame($e->id, $r['evento_id']);
        $this->assertSame($e->titulo, $r['evento_titulo']);
        $this->assertCount(2, $r['asientos']);
        $this->assertEqualsCanonicalizing([$ids[0], $ids[1]], array_column($r['asientos'], 'id'));
        $this->assertLessThanOrEqual(300, $r['segundos_restantes']);
        $this->assertGreaterThan(290, $r['segundos_restantes']);
        $this->assertNotEmpty($r['expira_en']);
        $this->assertArrayHasKey('etiqueta', $r['asientos'][0]);
        $this->assertGreaterThan(0, $r['asientos'][0]['precio_base']);
        $this->assertArrayHasKey('comision', $r['asientos'][0]);
    }

    public function test_una_reserva_vencida_ya_no_aparece(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        app(CompraService::class)->reservarAsientos($cliente, $e->id, [$ids[0]]);
        AsientoEvento::where('evento_id', $e->id)->update(['reservado_hasta' => now()->subSecond()]);

        $this->actingAs($cliente)->getJson('/api/boletos/reserva-activa')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_una_reserva_ya_ligada_a_una_orden_no_es_una_reserva_en_curso(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        app(CompraService::class)->reservarAsientos($cliente, $e->id, [$ids[0]]);
        $venta = Venta::create(['usuario_id' => $cliente->id, 'evento_id' => $e->id, 'monto_neto' => 1, 'total_comisiones' => 0, 'monto_total' => 1, 'estatus_pago' => 'pendiente', 'metodo_pago' => 'tarjeta', 'fecha_venta' => now()]);
        AsientoEvento::where('evento_id', $e->id)->where('asiento_id', $ids[0])->update(['venta_id' => $venta->id]);

        $this->actingAs($cliente)->getJson('/api/boletos/reserva-activa')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_nadie_ve_la_reserva_de_otro_usuario(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        app(CompraService::class)->reservarAsientos(User::factory()->create(), $e->id, [$ids[0]]);

        $this->actingAs(User::factory()->create())->getJson('/api/boletos/reserva-activa')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_reservar_de_nuevo_reemplaza_la_reserva_propia(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        $compra = app(CompraService::class);
        $compra->reservarAsientos($cliente, $e->id, [$ids[0]]);
        $compra->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1], $ids[2]]);

        $r = $this->actingAs($cliente)->getJson('/api/boletos/reserva-activa')->json('data');

        $this->assertCount(3, $r['asientos']);
    }
}
