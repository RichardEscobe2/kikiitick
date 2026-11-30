<?php

namespace Tests\Feature\Dinero;

use App\Models\AsientoEvento;
use App\Models\User;
use App\Models\Venta;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\SimulaMercadoPago;
use Tests\TestCase;

/** A-01 (acaparamiento y renovación de apartados) y A-02 (órdenes en efectivo). */
class AcaparamientoTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase, SimulaMercadoPago;

    private array $r;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->simularMercadoPago();
        $this->r = $this->crearEventoVendible(4, 6); // 24 butacas, tope 7
        $this->cliente = User::factory()->create(['telefono_verificado_at' => now()]);
    }

    private function ids(int $desde, int $n): array
    {
        return array_slice($this->r['asientoIds'], $desde, $n);
    }

    private function reservar(array $ids, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->cliente)->postJson('/api/boletos/reservar', ['evento_id' => $this->r['evento']->id, 'asiento_ids' => $ids]);
    }

    private function comprar(array $ids, string $metodo = 'tarjeta', ?User $u = null)
    {
        return $this->actingAs($u ?? $this->cliente)->postJson('/api/boletos/comprar', ['evento_id' => $this->r['evento']->id, 'asiento_ids' => $ids, 'metodo_pago' => $metodo]);
    }

    private function apartadas(?User $u = null): int
    {
        return AsientoEvento::where('estado', 'reservado')->where('reservado_por_usuario_id', ($u ?? $this->cliente)->id)->where('reservado_hasta', '>=', now())->count();
    }

    private function vence(int $asientoId): string
    {
        return AsientoEvento::where('asiento_id', $asientoId)->firstOrFail()->reservado_hasta->toIso8601String();
    }

    // ───────── A-01 ─────────

    public function test_peticiones_sucesivas_no_acumulan_butacas(): void
    {
        foreach ([0, 7, 14] as $desde) {
            $this->reservar($this->ids($desde, 7))->assertOk();
            $this->assertSame(7, $this->apartadas());
        }
        $this->assertSame(17, AsientoEvento::where('estado', 'disponible')->count());
    }

    public function test_el_tope_suma_lo_apartado_en_ordenes_pendientes(): void
    {
        $this->reservar($this->ids(0, 5))->assertOk();
        $this->comprar($this->ids(0, 5))->assertCreated();

        $this->reservar($this->ids(5, 3))->assertStatus(422)->assertJsonFragment(['message' => 'Este evento permite máximo 7 boleto(s) por persona. Ya tienes 0 comprado(s) y 5 apartado(s) en una orden pendiente.']);
        $this->reservar($this->ids(5, 2))->assertOk();
        $this->assertSame(7, $this->apartadas());
    }

    public function test_el_tope_suma_los_boletos_ya_comprados_y_no_los_revocados(): void
    {
        $this->reservar($this->ids(0, 6))->assertOk();
        $this->comprar($this->ids(0, 6))->assertCreated();
        $venta = Venta::firstOrFail();
        app(CompraService::class)->confirmarPagoAprobado($venta, '1');

        $this->reservar($this->ids(6, 2))->assertStatus(422);
        $this->reservar($this->ids(6, 1))->assertOk();

        $venta->accesos()->update(['estatus' => 'revocado']);
        $this->reservar($this->ids(6, 7))->assertOk();
    }

    public function test_el_tope_del_evento_manda_si_es_menor_y_es_por_persona(): void
    {
        $this->r['evento']->update(['max_boletos_por_orden' => 2]);
        $this->reservar($this->ids(0, 2))->assertOk();
        $this->comprar($this->ids(0, 2))->assertCreated();
        $this->reservar($this->ids(2, 1))->assertStatus(422);
        $this->reservar($this->ids(2, 2), User::factory()->create())->assertOk();
    }

    public function test_repetir_la_reserva_no_alarga_el_plazo(): void
    {
        $ids = $this->ids(0, 2);
        $primero = $this->reservar($ids)->assertOk()->json('expira_en');

        $this->travel(4)->minutes();
        $segundo = $this->reservar($ids)->assertOk();
        $this->assertSame($primero, $segundo->json('expira_en'));
        $this->assertSame($primero, $this->vence($ids[0]));
        $this->assertLessThanOrEqual(61, $segundo->json('tiempo_limite_seg'));

        // Añadir una butaca tampoco estira el reloj de las demás.
        $this->assertSame($primero, $this->reservar($this->ids(0, 3))->assertOk()->json('expira_en'));
    }

    public function test_soltar_y_volver_a_tomar_conserva_el_plazo_original(): void
    {
        $primero = $this->reservar($this->ids(0, 1))->assertOk()->json('expira_en');
        $this->travel(3)->minutes();
        $this->reservar($this->ids(1, 1))->assertOk();
        $this->assertSame($primero, $this->reservar($this->ids(0, 1))->assertOk()->json('expira_en'));
    }

    public function test_tras_dos_apartados_seguidos_la_butaca_descansa_para_esa_persona(): void
    {
        $ids = $this->ids(0, 1);
        $this->reservar($ids)->assertOk();
        $this->travel(6)->minutes();
        $this->reservar($ids)->assertOk();       // segundo y último consecutivo
        $this->travel(6)->minutes();
        $this->reservar($ids)->assertStatus(422);
        $this->reservar($this->ids(1, 1))->assertOk();                          // otras butacas sí
        $this->reservar($ids, User::factory()->create())->assertOk();           // otra persona sí

        $this->travel(30)->minutes();
        $this->reservar($ids)->assertOk();
    }

    public function test_comprar_reinicia_el_conteo_de_apartados(): void
    {
        $ids = $this->ids(0, 1);
        $this->reservar($ids)->assertOk();
        $this->comprar($ids)->assertCreated();
        app(CompraService::class)->confirmarPagoAprobado(Venta::firstOrFail(), '1');

        $this->assertNull(AsientoEvento::where('asiento_id', $ids[0])->value('hold_usuario_id'));
    }

    // ───────── A-02 ─────────

    public function test_el_efectivo_exige_telefono_verificado(): void
    {
        $sin = User::factory()->create();
        $this->reservar($this->ids(0, 1), $sin)->assertOk();
        $this->comprar($this->ids(0, 1), 'oxxo', $sin)->assertStatus(422)->assertJsonFragment(['message' => 'Para pagar en efectivo verifica tu teléfono en «Mi perfil».']);
        $this->assertSame(0, Venta::count());
        $this->actingAs($sin)->getJson('/api/boletos/reserva-activa')->assertJsonPath('data.efectivo.disponible', false)->assertJsonPath('data.efectivo.codigo', 'telefono_no_verificado');
        $this->comprar($this->ids(0, 1), 'tarjeta', $sin)->assertCreated();
    }

    public function test_solo_una_orden_en_efectivo_pendiente_por_persona_y_evento(): void
    {
        $this->reservar($this->ids(0, 2))->assertOk();
        $this->comprar($this->ids(0, 2), 'oxxo')->assertCreated();

        $this->reservar($this->ids(2, 1))->assertOk();
        $this->comprar($this->ids(2, 1), 'oxxo')->assertStatus(422);
        $this->comprar($this->ids(2, 1), 'tarjeta')->assertCreated();
        // Tampoco se logra cambiando el método de una orden de tarjeta ya creada.
        $this->comprar($this->ids(2, 1), 'oxxo')->assertStatus(422);
        $this->assertSame(1, Venta::where('metodo_pago', 'oxxo')->count());

        $otro = $this->crearEventoVendible();
        app(CompraService::class)->reservarAsientos($this->cliente, $otro['evento']->id, [$otro['asientoIds'][0]]);
        app(CompraService::class)->procesarCompra($this->cliente, $otro['evento']->id, [$otro['asientoIds'][0]], 'oxxo');
        $this->assertSame(2, Venta::where('metodo_pago', 'oxxo')->count());
    }

    public function test_el_efectivo_se_desactiva_a_menos_de_24_horas_del_evento(): void
    {
        $this->r['evento']->update(['fecha_hora' => now(config('kikitick.zona_horaria_eventos'))->addHours(23)->format('Y-m-d H:i:s')]);
        $this->reservar($this->ids(0, 1))->assertOk();
        $this->comprar($this->ids(0, 1), 'oxxo')->assertStatus(422);
        $this->actingAs($this->cliente)->getJson('/api/boletos/reserva-activa')->assertJsonPath('data.efectivo.codigo', 'evento_proximo');
        $this->assertSame(0, Venta::count());
    }

    public function test_el_apartado_en_efectivo_dura_12_horas_no_se_renueva_y_vence_solo(): void
    {
        $this->travelTo(now()->startOfSecond());
        $ids = $this->ids(0, 2);
        $this->reservar($ids)->assertOk();
        $this->comprar($ids, 'oxxo')->assertCreated();
        $venta = Venta::firstOrFail();
        $limite = $venta->pagoExpiraAt()->toIso8601String();
        $this->assertSame(now()->addHours(12)->toIso8601String(), $limite);

        // Ir a tarjeta acorta el apartado; volver a efectivo no cuenta las horas desde cero.
        $this->travel(2)->minutes();
        $this->comprar($ids, 'tarjeta')->assertCreated();
        $this->assertTrue($venta->fresh()->pagoExpiraAt()->lte(now()->addMinutes(5)));
        $this->comprar($ids, 'oxxo')->assertCreated();
        $this->assertSame($limite, $venta->fresh()->pagoExpiraAt()->toIso8601String());

        $this->travel(11)->hours();
        $this->artisan('kikiitick:cancelar-ventas-pendientes-expiradas');
        $this->assertSame('pendiente', $venta->fresh()->estatus_pago);
        $this->travel(2)->hours();
        $this->artisan('kikiitick:cancelar-ventas-pendientes-expiradas');
        $this->assertSame('cancelado', $venta->fresh()->estatus_pago);
        $this->assertSame(0, AsientoEvento::where('estado', 'reservado')->count());
    }
}
