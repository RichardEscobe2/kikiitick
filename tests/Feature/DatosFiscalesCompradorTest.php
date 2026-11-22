<?php

namespace Tests\Feature;

use App\Models\DatosFiscales;
use App\Models\User;
use App\Models\Venta;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** Datos fiscales del comprador (solicitud de factura) y la bandera `requiere_factura` en la compra en línea. */
class DatosFiscalesCompradorTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private array $payload = [
        'rfc' => 'xaxx010101000', 'razon_social' => 'Rodrigo Sánchez Gómez', 'regimen_fiscal' => '605',
        'codigo_postal' => '06000', 'uso_cfdi' => 'G03', 'correo_facturacion' => 'facturas@ejemplo.com',
    ];

    public function test_requiere_sesion(): void
    {
        $this->getJson('/api/perfil/datos-fiscales')->assertUnauthorized();
        $this->putJson('/api/perfil/datos-fiscales', $this->payload)->assertUnauthorized();
    }

    public function test_sin_datos_devuelve_null_y_put_los_crea_normalizando_el_rfc(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->getJson('/api/perfil/datos-fiscales')->assertOk()->assertJsonPath('data', null);

        $this->actingAs($u)->putJson('/api/perfil/datos-fiscales', $this->payload)->assertOk()
            ->assertJsonPath('data.rfc', 'XAXX010101000')->assertJsonPath('data.uso_cfdi', 'G03')->assertJsonPath('data.regimen_fiscal', '605');

        $this->assertSame(1, DatosFiscales::count());
        $this->actingAs($u)->getJson('/api/perfil/datos-fiscales')->assertJsonPath('data.razon_social', 'Rodrigo Sánchez Gómez');
    }

    public function test_put_actualiza_sin_duplicar_y_cada_usuario_ve_solo_los_suyos(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->actingAs($a)->putJson('/api/perfil/datos-fiscales', $this->payload)->assertOk();
        $this->actingAs($a)->putJson('/api/perfil/datos-fiscales', array_merge($this->payload, ['codigo_postal' => '03100']))->assertOk();

        $this->assertSame(1, DatosFiscales::count());
        $this->assertSame('03100', $a->fresh()->datosFiscales->codigo_postal);
        $this->actingAs($b)->getJson('/api/perfil/datos-fiscales')->assertJsonPath('data', null);
    }

    public function test_validaciones(): void
    {
        $u = User::factory()->create();
        $malo = fn (array $cambio) => $this->actingAs($u)->putJson('/api/perfil/datos-fiscales', array_merge($this->payload, $cambio))->assertStatus(422);

        $malo(['rfc' => 'ABC'])->assertJsonValidationErrors('rfc');
        $malo(['rfc' => 'XAXX0101010001234'])->assertJsonValidationErrors('rfc');
        $malo(['codigo_postal' => '123'])->assertJsonValidationErrors('codigo_postal');
        $malo(['regimen_fiscal' => '999'])->assertJsonValidationErrors('regimen_fiscal');
        $malo(['uso_cfdi' => 'ZZZ'])->assertJsonValidationErrors('uso_cfdi');
        $malo(['razon_social' => ''])->assertJsonValidationErrors('razon_social');
        $malo(['correo_facturacion' => 'no-es-correo'])->assertJsonValidationErrors('correo_facturacion');
        $this->assertSame(0, DatosFiscales::count());
    }

    public function test_el_correo_de_facturacion_es_opcional(): void
    {
        $this->actingAs(User::factory()->create())->putJson('/api/perfil/datos-fiscales', array_diff_key($this->payload, ['correo_facturacion' => 1]))->assertOk();
    }

    // ───────── requiere_factura en la compra ─────────

    private function comprar(User $u, array $extra = [])
    {
        // Mercado Pago no se llama de verdad: solo importa lo que se guarda en la venta.
        $this->mock(MercadoPagoService::class, function ($m) {
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('crearPreferencia')->andReturn(['id' => 'pref-1', 'init_point' => 'https://mp.test/pagar']);
        });
        $r = $this->crearEventoVendible(1, 3);
        $this->actingAs($u)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]]])->assertOk();

        return $this->actingAs($u)->postJson('/api/boletos/comprar', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]], 'metodo_pago' => 'tarjeta'] + $extra);
    }

    public function test_pedir_factura_sin_datos_fiscales_registrados_es_422(): void
    {
        $this->comprar(User::factory()->create(), ['requiere_factura' => true])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'datos fiscales'));
        $this->assertSame(0, Venta::count());
    }

    public function test_la_compra_guarda_la_bandera_de_factura(): void
    {
        $u = User::factory()->create();
        DatosFiscales::create(['usuario_id' => $u->id, 'rfc' => 'XAXX010101000', 'razon_social' => 'X', 'regimen_fiscal' => '605', 'codigo_postal' => '06000', 'uso_cfdi' => 'G03']);

        $this->comprar($u, ['requiere_factura' => true]);
        $this->assertTrue((bool) Venta::firstOrFail()->requiere_factura);
    }

    public function test_sin_pedir_factura_la_bandera_queda_en_falso_y_es_booleana_estricta(): void
    {
        $this->comprar(User::factory()->create())->assertSuccessful();
        $this->assertFalse((bool) Venta::firstOrFail()->requiere_factura);

        $this->comprar(User::factory()->create(), ['requiere_factura' => 'quizá'])->assertStatus(422)->assertJsonValidationErrors('requiere_factura');
    }
}
