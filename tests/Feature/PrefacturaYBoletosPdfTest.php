<?php

namespace Tests\Feature;

use App\Models\AuditoriaEvento;
use App\Models\DatosFiscales;
use App\Models\Prefactura;
use App\Models\User;
use App\Models\Venta;
use App\Services\CompraService;
use App\Services\MercadoPagoService;
use App\Services\PrefacturaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** Pre-factura (no es CFDI): copia fiscal al comprar, sello UTC + SHA-256 al pagar, y PDF solo para su dueño. */
class PrefacturaYBoletosPdfTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->partialMock(MercadoPagoService::class, function (MockInterface $m) {
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('crearPreferencia')->andReturn(['id' => 'p', 'init_point' => 'https://mp.test']);
        });
        $this->cliente = User::factory()->create();
        DatosFiscales::create(['usuario_id' => $this->cliente->id, 'rfc' => 'XAXX010101000', 'razon_social' => 'Público en General', 'regimen_fiscal' => '616', 'codigo_postal' => '56100', 'uso_cfdi' => 'S01']);
    }

    private function comprar(bool $factura): Venta
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $ids = array_slice($r['asientoIds'], 0, 2);
        $this->actingAs($this->cliente)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids])->assertOk();
        $this->actingAs($this->cliente)->postJson('/api/boletos/comprar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids, 'metodo_pago' => 'tarjeta', 'requiere_factura' => $factura]);

        return Venta::latest('id')->firstOrFail();
    }

    public function test_al_confirmarse_el_pago_se_sella_una_sola_vez_con_hash_verificable_y_bitacora(): void
    {
        $venta = $this->comprar(true);
        $this->assertNull(Prefactura::firstOrFail()->hash, 'sin pago no hay sello');
        // Los datos se copian al comprar: cambiarlos después no altera la pre-factura.
        DatosFiscales::first()->update(['razon_social' => 'Otro nombre']);

        app(CompraService::class)->confirmarPagoAprobado($venta);
        $p = Prefactura::firstOrFail();

        $this->assertSame('Público en General', $p->razon_social);
        $this->assertSame([$venta->folio, '620.00'], [$p->folio, number_format((float) $p->monto, 2, '.', '')]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $p->sellado_en);
        $this->assertSame(hash('sha256', "{$venta->id}|XAXX010101000|620.00|{$p->sellado_en}|{$venta->folio}"), $p->hash);
        $this->assertTrue(AuditoriaEvento::where('accion', 'Pre-factura sellada')->exists());

        $this->travel(5)->minutes();
        app(PrefacturaService::class)->sellar($venta);
        $this->assertSame($p->hash, Prefactura::firstOrFail()->hash);
        $this->assertNotSame('XAXX010101000', \DB::table('prefacturas')->value('rfc'), 'el RFC se guarda cifrado');
    }

    public function test_sin_requerir_factura_no_se_crea_nada(): void
    {
        app(CompraService::class)->confirmarPagoAprobado($this->comprar(false));

        $this->assertSame(0, Prefactura::count());
    }

    public function test_los_pdf_son_solo_del_dueno_o_del_admin_y_de_ordenes_pagadas(): void
    {
        $venta = $this->comprar(true);
        $this->actingAs($this->cliente)->get("/api/ventas/{$venta->id}/boletos.pdf")->assertNotFound();
        app(CompraService::class)->confirmarPagoAprobado($venta);

        foreach (['boletos', 'prefactura'] as $doc) {
            $r = $this->actingAs($this->cliente)->get("/api/ventas/{$venta->id}/{$doc}.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $r->getContent());
            $this->actingAs(User::factory()->create())->get("/api/ventas/{$venta->id}/{$doc}.pdf")->assertNotFound();
            $this->actingAs(User::factory()->admin()->create())->get("/api/ventas/{$venta->id}/{$doc}.pdf")->assertOk();
        }
        $this->actingAs($this->cliente)->getJson('/api/mis-boletos')->assertJsonPath('0.prefactura', true);
    }
}
