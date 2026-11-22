<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\Suscripcion;
use App\Models\User;
use App\Services\CompraService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** RN-21 / RN-22 · D2 y D3: el porcentaje y los meses llegan de la cotización a la suscripción, al evento y a la venta. */
class ComisionPorcentajeTest extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, RefreshDatabase;

    public function test_la_suscripcion_nace_con_el_porcentaje_y_los_meses_cotizados(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [10000], 12);
        $s->update(['comision_porcentaje' => 9.5, 'meses_contrato' => 18]);

        $suscripcion = app(SuscripcionService::class)->crearDesdeSolicitud($s->fresh(), $s->recintos, collect());

        $this->assertEquals(9.5, $suscripcion->comision_porcentaje);
        $this->assertSame(18, (int) $suscripcion->meses_contrato);
        $this->assertTrue($suscripcion->vigente_hasta->isSameDay(today()->addMonths(18)));
    }

    public function test_sin_porcentaje_cotizado_se_usa_el_6_por_defecto_y_12_meses(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [10000], 12);
        $s->update(['comision_porcentaje' => null, 'meses_contrato' => null]);

        $suscripcion = app(SuscripcionService::class)->crearDesdeSolicitud($s->fresh(), $s->recintos, collect());

        $this->assertEquals(6, $suscripcion->comision_porcentaje);
        $this->assertTrue($suscripcion->vigente_hasta->isSameDay(today()->addYear()));
    }

    public function test_el_evento_congela_el_porcentaje_de_la_suscripcion_al_crearse(): void
    {
        $org = User::factory()->organizador()->create();
        $teatro = $this->crearEventoVendible(2, 3, 300, 0, $org)['teatro'];
        Suscripcion::create(['usuario_id' => $org->id, 'monto_anual' => 1, 'comision_por_boleto' => 0, 'comision_porcentaje' => 8, 'meses_contrato' => 12, 'vigente_desde' => today(), 'vigente_hasta' => today()->addYear(), 'estatus' => 'activa']);

        $r = $this->actingAs($org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $teatro->id, 'titulo' => 'Gira', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(30)->toDateTimeString(),
        ]);

        $r->assertCreated();
        $this->assertEquals(8, Evento::findOrFail($r->json('evento.id'))->comision_porcentaje);
    }

    public function test_la_venta_cobra_el_porcentaje_del_precio_y_lo_congela_por_linea(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible(1, 3, 300, 0);
        $e->update(['comision_porcentaje' => 6]);
        $cliente = User::factory()->create();
        $compra = app(CompraService::class);
        $compra->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1]]);

        $venta = $compra->procesarCompra($cliente, $e->id, [$ids[0], $ids[1]], 'tarjeta');

        $this->assertEquals(600.00, $venta->monto_neto);
        $this->assertEquals(36.00, $venta->total_comisiones);   // 6 % de 300 = 18 por boleto
        $this->assertEquals(636.00, $venta->monto_total);
        $this->assertEquals([18.0, 18.0], $venta->detalles()->pluck('comision_unitaria')->map(fn ($c) => (float) $c)->all());

        // Un cambio posterior del porcentaje no toca lo ya vendido.
        $e->update(['comision_porcentaje' => 12]);
        $this->assertEquals(36.00, $venta->fresh()->total_comisiones);
    }

    public function test_el_porcentaje_se_redondea_a_centavos(): void
    {
        $e = new Evento(['comision_porcentaje' => 6]);

        $this->assertSame(10.0, $e->comisionPorBoleto(166.66));   // 9.9996 → 10.00
        $this->assertSame(0.0, $e->comisionPorBoleto(0));
    }

    public function test_un_evento_heredado_sin_porcentaje_conserva_el_monto_fijo(): void
    {
        $e = new Evento(['comision_por_boleto' => 12, 'comision_porcentaje' => null]);

        $this->assertSame(17.0, $e->comisionPorBoleto(300, 5.0));
    }

    public function test_el_mapa_publico_expone_el_cargo_de_cada_zona_ya_calculado(): void
    {
        ['evento' => $e] = $this->crearEventoVendible(1, 3, 500, 0);
        $e->update(['comision_porcentaje' => 6]);

        $r = $this->getJson("/api/eventos/{$e->id}/mapa")->assertOk();

        $this->assertEquals(0, $r->json('evento.comision_por_boleto'));
        $this->assertEquals(30.0, $r->json('zonas.0.comision_unitaria'));
    }

    public function test_el_catalogo_publica_las_reglas_una_sola_vez(): void
    {
        $r = $this->getJson('/api/catalogos')->assertOk()->json('reglas');

        $this->assertEquals([6, 12, 12, 30], [$r['comision_defecto'], $r['comision_maxima'], $r['contrato_meses_defecto'], $r['contrato_meses_maximo']]);
    }
}
