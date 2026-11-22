<?php

namespace Tests\Feature\Security;

use App\Models\DetalleVenta;
use App\Models\Evento;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** OWASP A04 · el cliente NUNCA fija precios, comisiones ni totales: los calcula el servidor desde la zona, el evento y la suscripción. */
class ManipulacionPreciosTest extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private const TRAMPA = ['precio' => 1, 'precio_unitario' => 1, 'precio_base' => 1, 'monto_total' => 1, 'monto_neto' => 1, 'total' => 1, 'total_comisiones' => 0, 'comision' => 0, 'comision_unitaria' => 0, 'comision_por_boleto' => 0, 'comision_porcentaje' => 0, 'estatus_pago' => 'pagado', 'metodo_pago_override' => 'x'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_la_compra_online_ignora_precios_totales_y_comisiones_del_cliente(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $this->partialMock(MercadoPagoService::class, function ($m) {
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('crearPreferencia')->andReturn(['id' => 'p', 'init_point' => 'https://mp.test']);
        });
        $cliente = User::factory()->create();
        $ids = array_slice($r['asientoIds'], 0, 2);
        $this->actingAs($cliente)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids] + self::TRAMPA)->assertOk();
        $this->actingAs($cliente)->postJson('/api/boletos/comprar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids, 'metodo_pago' => 'tarjeta'] + self::TRAMPA);

        $venta = Venta::firstOrFail();
        $this->assertSame('pendiente', $venta->estatus_pago, 'el cliente no puede marcar la orden como pagada');
        // 2 boletos × $300 + $10 fijos de comisión del evento cada uno = 600 + 20.
        $this->assertEquals([600.0, 20.0, 620.0], [(float) $venta->monto_neto, (float) $venta->total_comisiones, (float) $venta->monto_total]);
        foreach (DetalleVenta::where('venta_id', $venta->id)->get() as $l) {
            $this->assertEquals([300.0, 10.0], [(float) $l->precio_unitario, (float) $l->comision_unitaria]);
        }
    }

    public function test_la_venta_en_taquilla_ignora_precios_y_comision_del_cliente(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);

        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'] + self::TRAMPA)->assertCreated();

        $venta = Venta::firstOrFail();
        $this->assertEquals([300.0, 0.0, 300.0], [(float) $venta->monto_neto, (float) $venta->total_comisiones, (float) $venta->monto_total]);
    }

    public function test_el_organizador_no_fija_su_propia_comision_ni_la_imagen_se_cuela_como_precio(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $org = User::factory()->organizador()->conSuscripcion(10)->create();
        $teatro = $r['teatro'];
        $teatro->update(['usuario_id' => $org->id]);

        $id = $this->actingAs($org)->postJson('/api/organizador/eventos', ['teatro_id' => $teatro->id, 'titulo' => 'Mío', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(9)->toDateTimeString()] + self::TRAMPA)->assertCreated()->json('evento.id');
        $evento = Evento::findOrFail($id);
        $this->assertEquals(10.0, (float) $evento->comision_por_boleto, 'la comisión sale de la suscripción, no del payload (0)');
        $this->assertEquals(6.0, (float) $evento->comision_porcentaje, 'el porcentaje pactado (6 % por defecto), no el que mandó el cliente (0)');
        $this->assertSame('borrador', $evento->estatus);
    }

    public function test_el_corte_de_caja_recalcula_lo_esperado_en_el_servidor(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'])->assertCreated();

        $res = $this->actingAs($r['organizador'])->postJson('/api/organizador/cortes-taquilla', ['fecha' => today()->toDateString(), 'taquilla_id' => $caja->id, 'vendedor_id' => $cajero->id, 'efectivo_contado' => 300, 'efectivo_sistema' => 1, 'total_sistema' => 1, 'tarjeta_sistema' => 999, 'diferencia' => 5000])->assertCreated();
        $this->assertEquals([300.0, 0.0, 0.0], [$res->json('corte.efectivo_sistema'), $res->json('corte.tarjeta_sistema'), $res->json('corte.diferencia')]);
    }

    public function test_la_cotizacion_solo_la_fija_el_admin_y_respeta_los_topes_del_servidor(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null], 5, 'pendiente_cotizacion');
        $this->verificarRequeridos($s);
        $this->dictaminarTodos($s);
        $rid = $s->recintos->first()->id;

        // El solicitante (o cualquier no-admin) no cotiza; el admin no puede saltarse el tope del 12 %.
        $this->actingAs($s->usuario)->putJson("/api/admin/solicitudes-organizador/{$s->id}/cotizar", $this->payloadCotizacion([$rid => 1]))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->putJson("/api/admin/solicitudes-organizador/{$s->id}/cotizar", $this->payloadCotizacion([$rid => 1000], ['comision_porcentaje' => 50]))->assertStatus(422);
        $this->assertSame('pendiente_cotizacion', $s->fresh()->estatus);
    }
}
