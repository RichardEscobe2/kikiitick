<?php

namespace Tests\Feature;

use App\Models\AsientoEvento;
use App\Models\User;
use App\Models\Venta;
use App\Services\CompraService;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** RF-22 · F2-04: sin credenciales de Mercado Pago se falla limpio, antes de crear la venta; comandos de diagnóstico y simulación. */
class PagoNoConfiguradoTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private function reservar(User $u): array
    {
        $r = $this->crearEventoVendible(1, 3);
        $this->actingAs($u)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]]])->assertOk();

        return $r;
    }

    private function comprar(User $u, array $r)
    {
        return $this->actingAs($u)->postJson('/api/boletos/comprar', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]], 'metodo_pago' => 'tarjeta']);
    }

    public function test_sin_token_responde_503_sin_crear_ventas_y_conserva_la_reserva(): void
    {
        config(['services.mercadopago.access_token' => '']);
        $u = User::factory()->create();
        $r = $this->reservar($u);

        $this->comprar($u, $r)->assertStatus(503)->assertJsonPath('codigo', 'pago_no_configurado');

        $this->assertSame(0, Venta::count());
        $this->assertSame('reservado', AsientoEvento::where('evento_id', $r['evento']->id)->where('asiento_id', $r['asientoIds'][0])->value('estado'));
    }

    public function test_el_motivo_tecnico_solo_se_revela_fuera_de_produccion(): void
    {
        config(['services.mercadopago.access_token' => '   ']);
        $u = User::factory()->create();
        $r = $this->reservar($u);

        $this->comprar($u, $r)->assertStatus(503)->assertJsonPath('message', fn ($m) => str_contains($m, 'no está disponible') && str_contains($m, 'MERCADOPAGO_ACCESS_TOKEN'));

        $this->app['env'] = 'production';
        $this->withoutMiddleware();   // en «production» el CSRF vuelve a exigirse en las pruebas; aquí solo importa el mensaje
        $mensaje = $this->comprar($u, $r)->assertStatus(503)->json('message');
        $this->assertSame('El pago en línea no está disponible por el momento.', $mensaje);
        $this->assertStringNotContainsString('MERCADOPAGO', $mensaje);
    }

    public function test_con_token_la_compra_crea_la_orden_y_devuelve_el_init_point(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-123456789-abcd']);
        $this->mock(MercadoPagoService::class, function ($m) {
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('crearPreferencia')->andReturn(['id' => 'pref-1', 'init_point' => 'https://mp.test/pagar']);
        });
        $u = User::factory()->create();
        $r = $this->reservar($u);

        $this->comprar($u, $r)->assertSuccessful()->assertJsonPath('init_point', 'https://mp.test/pagar');
        $this->assertSame(1, Venta::count());
    }

    public function test_el_servicio_nunca_entrega_un_token_vacio_al_sdk(): void
    {
        config(['services.mercadopago.access_token' => '']);
        $this->assertFalse(app(MercadoPagoService::class)->estaConfigurado());

        config(['services.mercadopago.access_token' => 'APP_USR-1']);
        $this->assertTrue(app(MercadoPagoService::class)->estaConfigurado());
    }

    public function test_el_webhook_sin_secreto_configurado_responde_401(): void
    {
        config(['services.mercadopago.webhook_secret' => '']);

        $this->postJson('/api/pagos/webhook', ['type' => 'payment', 'data' => ['id' => '1']])->assertStatus(401);
    }

    // ───────── Comandos ─────────

    public function test_el_diagnostico_no_imprime_secretos_y_marca_lo_que_falta(): void
    {
        config(['services.mercadopago.access_token' => 'APP_USR-123456789012-SECRETO-9876', 'services.mercadopago.webhook_secret' => 'super-secreto-webhook']);
        Http::fake(['api.mercadopago.com/users/me' => Http::response(['nickname' => 'TESTUSER1'], 200)]);

        $this->artisan('kikiitick:pagos-diagnostico')
            ->expectsOutputToContain('MERCADOPAGO_ACCESS_TOKEN: presente (APP_USR-…9876)')
            ->expectsOutputToContain('válido para la cuenta «TESTUSER1»')
            ->doesntExpectOutputToContain('SECRETO')
            ->doesntExpectOutputToContain('super-secreto-webhook')
            ->assertExitCode(0);
    }

    public function test_el_diagnostico_omite_auto_return_y_webhook_en_despliegue_por_ip_http(): void
    {
        config(['services.mercadopago.access_token' => 'APP_USR-123456789012-X-9876', 'app.frontend_url' => 'http://3.23.60.142', 'app.url' => 'http://3.23.60.142']);
        url()->forceRootUrl('http://3.23.60.142');

        $this->artisan('kikiitick:pagos-diagnostico', ['--sin-red' => true])
            ->expectsOutputToContain('se omite auto_return')
            ->expectsOutputToContain('se omite notification_url')
            ->assertExitCode(0);
    }

    public function test_el_diagnostico_envia_auto_return_y_webhook_con_dominio_https(): void
    {
        config(['services.mercadopago.access_token' => 'APP_USR-123456789012-X-9876', 'app.frontend_url' => 'https://kikiitick.com', 'app.url' => 'https://kikiitick.com']);
        url()->forceRootUrl('https://kikiitick.com');

        $this->artisan('kikiitick:pagos-diagnostico', ['--sin-red' => true])
            ->expectsOutputToContain('se envía auto_return')
            ->expectsOutputToContain('se envía notification_url')
            ->assertExitCode(0);
    }

    public function test_el_diagnostico_sin_token_lo_dice_y_falla(): void
    {
        config(['services.mercadopago.access_token' => '']);

        $this->artisan('kikiitick:pagos-diagnostico', ['--sin-red' => true])
            ->expectsOutputToContain('MERCADOPAGO_ACCESS_TOKEN: ausente')
            ->expectsOutputToContain('DESHABILITADO')
            ->assertExitCode(1);
    }

    public function test_simular_pago_exige_confirm_y_confirma_la_venta_una_sola_vez(): void
    {
        Mail::fake();
        $u = User::factory()->create(['telefono_verificado_at' => now()]);
        $r = $this->crearEventoVendible(1, 3);
        app(CompraService::class)->reservarAsientos($u, $r['evento']->id, [$r['asientoIds'][0]]);
        $venta = app(CompraService::class)->procesarCompra($u, $r['evento']->id, [$r['asientoIds'][0]], 'oxxo');

        $this->artisan('kikiitick:simular-pago', ['venta' => $venta->id])->expectsOutputToContain('--confirm')->assertExitCode(1);
        $this->assertSame('pendiente', $venta->fresh()->estatus_pago);

        $this->artisan('kikiitick:simular-pago', ['venta' => $venta->id, '--confirm' => true])->expectsOutputToContain('confirmada')->assertExitCode(0);
        $this->assertSame('pagado', $venta->fresh()->estatus_pago);

        $this->artisan('kikiitick:simular-pago', ['venta' => $venta->id, '--confirm' => true])->expectsOutputToContain('no está pendiente')->assertExitCode(1);
    }

    public function test_simular_pago_se_niega_en_produccion(): void
    {
        $u = User::factory()->create();
        $r = $this->crearEventoVendible(1, 3);
        app(CompraService::class)->reservarAsientos($u, $r['evento']->id, [$r['asientoIds'][0]]);
        $venta = app(CompraService::class)->procesarCompra($u, $r['evento']->id, [$r['asientoIds'][0]], 'tarjeta');
        $this->app['env'] = 'production';

        $this->artisan('kikiitick:simular-pago', ['venta' => $venta->id, '--confirm' => true])->expectsOutputToContain('bloqueado en producción')->assertExitCode(1);
        $this->assertSame('pendiente', $venta->fresh()->estatus_pago);
    }

    public function test_simular_pago_con_una_venta_inexistente_falla_con_mensaje(): void
    {
        $this->artisan('kikiitick:simular-pago', ['venta' => 99999, '--confirm' => true])->expectsOutputToContain('No existe la venta')->assertExitCode(1);
    }
}
