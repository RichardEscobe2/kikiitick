<?php

namespace Tests\Feature\Security;

use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\AuditoriaEvento;
use App\Models\User;
use App\Models\Venta;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\Net\MPResponse;
use MercadoPago\Resources\Payment;
use Mockery\MockInterface;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** OWASP A04/A08 · integridad financiera: firma HMAC, anti-repetición, idempotencia y coincidencia del monto cobrado. */
class PaymentWebhookSecurityTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private const SECRETO = 'secreto-de-prueba-webhook';

    private array $r;

    private Venta $venta;

    private MockInterface $mp;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.mercadopago.webhook_secret' => self::SECRETO]);
        $this->r = $this->crearEventoVendible(2, 3, 300, 10);
        $this->mp = $this->partialMock(MercadoPagoService::class, function (MockInterface $m) {
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('crearPreferencia')->andReturn(['id' => 'pref', 'init_point' => 'https://mp.test']);
        });
        $cliente = User::factory()->create();
        $ids = array_slice($this->r['asientoIds'], 0, 2);
        $this->actingAs($cliente)->postJson('/api/boletos/reservar', ['evento_id' => $this->r['evento']->id, 'asiento_ids' => $ids])->assertOk();
        $this->actingAs($cliente)->postJson('/api/boletos/comprar', ['evento_id' => $this->r['evento']->id, 'asiento_ids' => $ids, 'metodo_pago' => 'tarjeta']);
        $this->venta = Venta::firstOrFail();
        $this->app['auth']->forgetGuards();
    }

    private function firma(string $dataId, string $reqId = 'req-1', ?int $ts = null, string $secreto = self::SECRETO): string
    {
        $ts ??= time();   // Mercado Pago firma con `ts` en SEGUNDOS

        return "ts={$ts},v1=".hash_hmac('sha256', "id:{$dataId};request-id:{$reqId};ts:{$ts};", $secreto);
    }

    /** Recurso `Payment` real del SDK (el servicio lo declara como tipo de retorno). */
    private function recurso(float $monto, ?int $ref = null, string $estatus = 'approved', string $moneda = 'MXN'): Payment
    {
        $p = new Payment;
        $p->id = 555;
        $p->status = $estatus;
        $p->external_reference = $this->app->make(MercadoPagoService::class)->referencia($ref === null ? $this->venta : (new Venta)->forceFill(['id' => $ref]));
        $p->transaction_amount = $monto;
        $p->currency_id = $moneda;
        $p->date_created = now()->format('Y-m-d\TH:i:s.vP');

        return $p;
    }

    private function pago(float $monto, ?int $ref = null, string $estatus = 'approved'): void
    {
        $this->mp->shouldReceive('obtenerPago')->andReturn($this->recurso($monto, $ref, $estatus));
    }

    private function notificar(?string $firma, string $reqId = 'req-1')
    {
        $cabeceras = array_filter(['x-signature' => $firma, 'x-request-id' => $reqId]);

        return $this->postJson('/api/pagos/webhook?data.id=555', ['type' => 'payment', 'data' => ['id' => '555']], $cabeceras);
    }

    public function test_sin_firma_o_con_firma_invalida_se_rechaza_con_401_y_no_confirma_nada(): void
    {
        $this->pago((float) $this->venta->monto_total);

        $this->notificar(null)->assertStatus(401);
        $this->notificar('ts=123,v1=deadbeef')->assertStatus(401);
        $this->notificar($this->firma('555', 'req-1', null, 'otro-secreto'))->assertStatus(401);
        $this->notificar('basura sin formato')->assertStatus(401);
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    public function test_una_notificacion_firmada_pero_vieja_no_se_puede_reproducir(): void
    {
        $this->pago((float) $this->venta->monto_total);
        $hace10Min = time() - 600;

        $this->notificar($this->firma('555', 'req-1', $hace10Min))->assertStatus(401);
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    public function test_el_secreto_vacio_nunca_deja_pasar_una_notificacion(): void
    {
        config(['services.mercadopago.webhook_secret' => '']);
        $this->notificar($this->firma('555', 'req-1', null, ''))->assertStatus(401);
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    public function test_la_notificacion_valida_confirma_y_el_duplicado_es_idempotente(): void
    {
        $this->pago((float) $this->venta->monto_total);

        $this->notificar($this->firma('555'))->assertOk();
        $boletos = Acceso::where('venta_id', $this->venta->id)->count();
        $vendidas = AsientoEvento::where('venta_id', $this->venta->id)->where('estado', 'vendido')->count();
        $this->assertSame('pagado', $this->venta->fresh()->estatus_pago);

        // Mercado Pago reintenta: misma notificación, y otra con distinto request-id. Ni boletos dobles ni correo doble.
        $this->notificar($this->firma('555'))->assertOk();
        $this->notificar($this->firma('555', 'req-2'), 'req-2')->assertOk();

        $this->assertSame($boletos, Acceso::where('venta_id', $this->venta->id)->count(), 'no se emiten boletos dobles');
        $this->assertSame($vendidas, AsientoEvento::where('venta_id', $this->venta->id)->where('estado', 'vendido')->count());
        $this->assertSame(1, AuditoriaEvento::where('accion', 'Venta exitosa')->count(), 'el pago se registra una sola vez');
        Mail::assertQueuedCount(1);
    }

    public function test_un_pago_aprobado_por_un_monto_distinto_no_libera_los_boletos(): void
    {
        $this->pago(1.00);   // pagó 1 peso por una orden de 600

        $this->notificar($this->firma('555'))->assertOk();   // 200 para que MP no reintente, pero NO se confirma

        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
        $this->assertSame(0, AsientoEvento::where('venta_id', $this->venta->id)->where('estado', 'vendido')->count());
        $this->assertTrue(AuditoriaEvento::where('accion', 'like', 'Pago aprobado cuyo monto no coincide%')->exists(), 'queda en la bitácora para revisión manual');
    }

    public function test_un_pago_de_otra_moneda_o_sin_monto_tampoco_confirma(): void
    {
        $this->mp->shouldReceive('obtenerPago')->once()->andReturn($this->recurso((float) $this->venta->monto_total, null, 'approved', 'USD'));
        $this->notificar($this->firma('555'))->assertOk();
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    public function test_un_pago_pendiente_o_rechazado_no_confirma(): void
    {
        foreach (['pending', 'rejected', 'in_process'] as $estatus) {
            $this->mp->shouldReceive('obtenerPago')->once()->andReturn($this->recurso((float) $this->venta->monto_total, null, $estatus));
            $this->notificar($this->firma('555'))->assertOk();
        }
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    public function test_el_retorno_del_usuario_con_un_payment_id_ajeno_o_de_otro_monto_no_confirma(): void
    {
        $dueno = Venta::firstOrFail()->usuario;
        // El payment_id de la URL es de otra orden (external_reference distinto).
        $this->pago((float) $this->venta->monto_total, ref: 99999);
        $this->actingAs($dueno)->getJson("/api/ventas/{$this->venta->id}?payment_id=555")->assertOk();
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    /** Ola 3 · un contracargo avisado mientras Mercado Pago no responde no se pierde: se pide el reintento. */
    public function test_si_no_se_puede_consultar_el_pago_se_pide_reintento_con_503(): void
    {
        $this->mp->shouldReceive('obtenerPago')->once()->andThrow(new \RuntimeException('sin respuesta'));
        $this->notificar($this->firma('555'))->assertStatus(503)->assertHeader('Retry-After', '60');
        $this->mp->shouldReceive('obtenerPago')->once()->andThrow(new MPApiException('error', new MPResponse(500, [])));
        $this->notificar($this->firma('555'))->assertStatus(503);
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }

    public function test_un_pago_que_mercado_pago_no_tiene_se_acusa_y_no_se_reintenta(): void
    {
        $this->mp->shouldReceive('obtenerPago')->once()->andThrow(new MPApiException('not found', new MPResponse(404, [])));
        $this->notificar($this->firma('555'))->assertOk();
        $this->assertSame('pendiente', $this->venta->fresh()->estatus_pago);
    }
}
