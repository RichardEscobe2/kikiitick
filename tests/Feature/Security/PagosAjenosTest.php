<?php

namespace Tests\Feature\Security;

use App\Models\AsientoEvento;
use App\Models\AuditoriaEvento;
use App\Models\User;
use App\Models\Venta;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use MercadoPago\Resources\Payment\PaymentSearchResult;
use MercadoPago\Resources\PaymentSearch;
use Mockery\MockInterface;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Otra base de datos con la misma cuenta de Mercado Pago reutiliza `external_reference` (el id de la venta). Un pago
 * creado ANTES que la orden no es de esa orden: ni la confirma, ni la bloquea, ni llena la bitácora.
 */
class PagosAjenosTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private Venta $venta;

    private MockInterface $mp;

    /** @var list<PaymentSearchResult> lo que «devuelve» la búsqueda de Mercado Pago */
    private array $pagos = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.mercadopago.reference_prefix' => 'prod-', 'services.mercadopago.reference_legacy_until' => null]);
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $this->mp = $this->partialMock(MercadoPagoService::class, function (MockInterface $m) {
            $m->shouldAllowMockingProtectedMethods();
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('crearPreferencia')->andReturn(['id' => 'pref', 'init_point' => 'https://mp.test']);
            // Como la API real: solo devuelve los pagos de la referencia consultada.
            $m->shouldReceive('consultarPagos')->andReturnUsing(function (string $referencia) {
                $b = new PaymentSearch;
                $b->results = array_values(array_filter($this->pagos, fn ($p) => $p->external_reference === $referencia));

                return $b;
            });
        });
        $cliente = User::factory()->create();
        $ids = array_slice($r['asientoIds'], 0, 2);
        $this->actingAs($cliente)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids])->assertOk();
        $this->actingAs($cliente)->postJson('/api/boletos/comprar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids, 'metodo_pago' => 'tarjeta']);
        $this->venta = Venta::firstOrFail();
    }

    private function pago(int $id, ?string $creado, ?float $monto = null, ?string $ref = null): PaymentSearchResult
    {
        $p = new PaymentSearchResult;
        $p->id = $id;
        $p->status = 'approved';
        $p->external_reference = $ref ?? 'prod-'.$this->venta->id;
        $p->transaction_amount = $monto ?? (float) $this->venta->monto_total;
        $p->currency_id = 'MXN';
        $p->date_created = $creado;
        $p->date_approved = $creado;

        return $p;
    }

    private function despues(): string
    {
        return $this->venta->created_at->copy()->addMinute()->setTimezone('-04:00')->format('Y-m-d\TH:i:s.vP');
    }

    private function antes(): string
    {
        return $this->venta->created_at->copy()->subHours(3)->setTimezone('-04:00')->format('Y-m-d\TH:i:s.vP');
    }

    private function correrComandos(): void
    {
        $this->travel(20)->minutes();
        $this->artisan('kikiitick:reconciliar-pagos-pendientes')->assertSuccessful();
        $this->artisan('kikiitick:cancelar-ventas-pendientes-expiradas')->assertSuccessful();
    }

    private function avisos(): int
    {
        return AuditoriaEvento::where('accion', 'like', 'Pago aprobado%')->count();
    }

    public function test_un_pago_anterior_a_la_orden_no_la_confirma_aunque_coincidan_monto_y_referencia(): void
    {
        $this->pagos = [$this->pago(1, $this->antes())];

        $this->travel(11)->minutes();
        $this->artisan('kikiitick:reconciliar-pagos-pendientes')->assertSuccessful();

        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    public function test_los_pagos_viejos_no_impiden_cancelar_la_orden_ni_llenan_la_bitacora(): void
    {
        $this->pagos = [$this->pago(1, $this->antes(), 1750.0), $this->pago(2, $this->antes())];

        $this->correrComandos();
        $this->correrComandos();

        $this->assertSame('cancelado', $this->venta->fresh()->estatus_pago);
        $this->assertSame(0, AsientoEvento::where('venta_id', $this->venta->id)->where('estado', 'reservado')->count());
        $this->assertSame(0, $this->avisos());
    }

    public function test_un_pago_sin_fecha_o_con_otra_referencia_se_ignora(): void
    {
        $this->pagos = [$this->pago(1, null), $this->pago(2, $this->despues(), ref: '99999')];

        $this->assertNull(app(MercadoPagoService::class)->buscarPagoAprobado($this->venta));
    }

    public function test_el_pago_propio_exacto_confirma_aunque_haya_pagos_viejos_y_de_otro_monto(): void
    {
        $this->pagos = [$this->pago(1, $this->despues(), 1.0), $this->pago(2, $this->antes()), $this->pago(3, $this->despues())];

        $this->travel(11)->minutes();
        $this->artisan('kikiitick:reconciliar-pagos-pendientes')->assertSuccessful();

        $this->assertSame('pagado', $this->venta->fresh()->estatus_pago);
    }

    public function test_un_pago_propio_por_otro_monto_deja_la_orden_para_revision_y_se_avisa_una_sola_vez(): void
    {
        $this->pagos = [$this->pago(1, $this->despues(), (float) $this->venta->monto_total - 0.5)];

        $this->correrComandos();
        $this->correrComandos();

        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
        $this->assertSame(1, $this->avisos());
    }

    // ───────── Prefijo por entorno en external_reference ─────────

    public function test_la_referencia_lleva_el_prefijo_configurado_y_se_deriva_del_entorno_si_falta(): void
    {
        $mp = app(MercadoPagoService::class);
        $this->assertSame('prod-'.$this->venta->id, $mp->referencia($this->venta));

        config(['services.mercadopago.reference_prefix' => 'qa equipo/1']);   // se sanea y se le añade el separador
        $this->assertSame('qaequipo1-'.$this->venta->id, $mp->referencia($this->venta));

        config(['services.mercadopago.reference_prefix' => '']);
        $this->assertSame('testing-'.$this->venta->id, $mp->referencia($this->venta));

        $this->app['env'] = 'production';
        $this->assertSame('prod-'.$this->venta->id, $mp->referencia($this->venta));
    }

    public function test_la_preferencia_se_envia_con_la_referencia_prefijada(): void
    {
        $enviado = null;
        $mp = \Mockery::mock(MercadoPagoService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $mp->shouldReceive('estaConfigurado')->andReturn(true);
        $mp->shouldReceive('enviarPreferencia')->once()->andReturnUsing(function (array $peticion) use (&$enviado) {
            $enviado = $peticion;

            return (object) ['id' => 'pref-1', 'init_point' => 'https://mp.test/pagar'];
        });

        $mp->crearPreferencia($this->venta, [['titulo' => 'Zona', 'cantidad' => 2, 'precio_unitario' => 300.0]]);

        $this->assertSame('prod-'.$this->venta->id, $enviado['external_reference']);
    }

    public function test_un_pago_de_otro_entorno_creado_despues_y_por_el_mismo_monto_ya_no_confirma(): void
    {
        $this->pagos = [$this->pago(1, $this->despues(), ref: 'local-'.$this->venta->id), $this->pago(2, $this->despues(), ref: (string) $this->venta->id)];
        $mp = app(MercadoPagoService::class);

        $this->assertNull($mp->buscarPagoAprobado($this->venta));
        $this->assertFalse($mp->coincideConVenta($this->pagos[0], $this->venta));
        $this->assertNull($mp->ventaDeReferencia('local-'.$this->venta->id));
        $this->assertNull($mp->ventaDeReferencia((string) $this->venta->id));
        $this->assertNull($mp->ventaDeReferencia('prod-'.$this->venta->id.'abc'));
        $this->assertTrue($this->venta->is($mp->ventaDeReferencia('prod-'.$this->venta->id)));
    }

    public function test_las_ordenes_anteriores_al_corte_aun_aceptan_la_referencia_numerica(): void
    {
        config(['services.mercadopago.reference_legacy_until' => $this->venta->created_at->copy()->addHour()->toIso8601String()]);
        $this->pagos = [$this->pago(1, $this->despues(), ref: (string) $this->venta->id)];

        $this->travel(11)->minutes();
        $this->artisan('kikiitick:reconciliar-pagos-pendientes')->assertSuccessful();

        $this->assertSame('pagado', $this->venta->fresh()->estatus_pago);
    }

    public function test_las_ordenes_posteriores_al_corte_rechazan_la_referencia_numerica(): void
    {
        config(['services.mercadopago.reference_legacy_until' => $this->venta->created_at->copy()->subHour()->toIso8601String()]);
        $this->pagos = [$this->pago(1, $this->despues(), ref: (string) $this->venta->id)];

        $this->assertNull(app(MercadoPagoService::class)->buscarPagoAprobado($this->venta));
    }

    public function test_una_referencia_numerica_vieja_sigue_exigiendo_fecha_posterior_a_la_orden(): void
    {
        config(['services.mercadopago.reference_legacy_until' => $this->venta->created_at->copy()->addHour()->toIso8601String()]);
        $this->pagos = [$this->pago(1, $this->antes(), ref: (string) $this->venta->id)];

        $this->assertNull(app(MercadoPagoService::class)->buscarPagoAprobado($this->venta));
    }
}
