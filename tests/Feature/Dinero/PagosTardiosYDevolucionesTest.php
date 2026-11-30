<?php

namespace Tests\Feature\Dinero;

use App\Mail\ConfirmacionCompraMail;
use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\AuditoriaEvento;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\AvisoDePago;
use App\Services\CompraService;
use App\Services\MercadoPagoService;
use App\Services\ReembolsoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\SimulaMercadoPago;
use Tests\TestCase;

/** A-03 (caducidad y pagos tardíos) y A-04 (devoluciones, contracargos y anulaciones). */
class PagosTardiosYDevolucionesTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase, SimulaMercadoPago;

    private array $r;

    private User $cliente;

    private User $admin;

    private MockInterface $mp;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        $this->mp = $this->simularMercadoPago();
        $this->r = $this->crearEventoVendible(2, 3, 300, 10);
        $this->cliente = User::factory()->create(['telefono_verificado_at' => now()]);
        $this->admin = User::factory()->create(['rol' => 'admin']);
    }

    private function orden(string $metodo = 'tarjeta', ?User $u = null, array $butacas = [0, 1]): Venta
    {
        $u ??= $this->cliente;
        $ids = array_map(fn ($i) => $this->r['asientoIds'][$i], $butacas);
        $svc = app(CompraService::class);
        $svc->reservarAsientos($u, $this->r['evento']->id, $ids);

        return $svc->procesarCompra($u, $this->r['evento']->id, $ids, $metodo);
    }

    private function vencerYCancelar(Venta $venta): void
    {
        $this->travel(20)->minutes();
        $this->artisan('kikiitick:cancelar-ventas-pendientes-expiradas')->assertSuccessful();
        $this->assertSame('cancelado', $venta->fresh()->estatus_pago);
    }

    private function pagada(int $pagoId = 555): Venta
    {
        $v = $this->orden();
        $this->pagoMp($v, $pagoId);
        $this->avisarWebhook($pagoId)->assertOk();

        return $v->fresh();
    }

    private function escanear(Acceso $a)
    {
        return $this->actingAs($this->r['organizador'])->postJson('/api/accesos/validar', ['codigo' => $a->token_qr, 'evento_id' => $this->r['evento']->id]);
    }

    // ───────── A-03 ─────────

    public function test_la_preferencia_caduca_con_el_apartado_y_con_tarjeta_no_ofrece_efectivo(): void
    {
        $this->travelTo(now()->startOfSecond());
        $venta = $this->orden();
        $enviado = null;
        $mp = \Mockery::mock(MercadoPagoService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $mp->shouldReceive('estaConfigurado')->andReturn(true);
        $mp->shouldReceive('enviarPreferencia')->andReturnUsing(function (array $p) use (&$enviado) {
            $enviado = $p;

            return (object) ['id' => 'p', 'init_point' => 'u'];
        });
        $mp->crearPreferencia($venta, [['titulo' => 'Z', 'cantidad' => 2, 'precio_unitario' => 300.0]]);

        $this->assertTrue($enviado['expires']);
        $this->assertSame($venta->pagoExpiraAt()->format('Y-m-d\TH:i:s.vP'), $enviado['expiration_date_to']);
        $this->assertSame(now()->format('Y-m-d\TH:i:s.vP'), $enviado['expiration_date_from']);
        $this->assertArrayNotHasKey('date_of_expiration', $enviado);
        $this->assertContains(['id' => 'ticket'], $enviado['payment_methods']['excluded_payment_types']);

        $efectivo = $this->orden('oxxo', null, [2]);
        $mp->crearPreferencia($efectivo, [['titulo' => 'Z', 'cantidad' => 1, 'precio_unitario' => 300.0]]);
        $this->assertSame($efectivo->pagoExpiraAt()->format('Y-m-d\TH:i:s.vP'), $enviado['date_of_expiration']);
        $this->assertSame($enviado['date_of_expiration'], $enviado['expiration_date_to']);
        $this->assertSame('oxxo', $enviado['payment_methods']['default_payment_method_id']);
    }

    public function test_pago_tardio_con_butacas_libres_recupera_la_orden(): void
    {
        $venta = $this->orden();
        $this->vencerYCancelar($venta);
        $this->pagoMp($venta);

        $this->avisarWebhook(555)->assertOk();

        $venta->refresh();
        $this->assertSame(['pagado', '555'], [$venta->estatus_pago, $venta->pago_id]);
        $this->assertSame(2, AsientoEvento::where('venta_id', $venta->id)->where('estado', 'vendido')->count());
        $this->assertSame(2, Acceso::where('venta_id', $venta->id)->where('estatus', 'pendiente')->count());
        $this->assertSame([], $this->reembolsosMp);
        Mail::assertQueued(ConfirmacionCompraMail::class, 1);
        $this->escanear($venta->accesos->first())->assertOk()->assertJsonPath('resultado', 'valido');
    }

    public function test_pago_tardio_con_una_butaca_ocupada_reembolsa_sin_quitarsela_a_nadie(): void
    {
        $venta = $this->orden();
        $this->vencerYCancelar($venta);
        $otro = User::factory()->create();
        app(CompraService::class)->reservarAsientos($otro, $this->r['evento']->id, [$this->r['asientoIds'][1]]);
        $this->pagoMp($venta);

        $this->avisarWebhook(555)->assertOk();
        $this->avisarWebhook(555)->assertOk(); // Mercado Pago repite avisos

        $this->assertSame('reembolsado', $venta->fresh()->estatus_pago);
        $this->assertSame([['555', 'kt-reembolso-'.Reembolso::firstOrFail()->id.'-555']], $this->reembolsosMp);
        $this->assertSame('completado', Reembolso::firstOrFail()->estado);
        $this->assertSame(0, Acceso::where('venta_id', $venta->id)->where('estatus', '!=', 'revocado')->count());
        $this->assertSame(0, AsientoEvento::where('venta_id', $venta->id)->count(), 'ni siquiera conserva la butaca que seguía libre');
        $this->assertSame($otro->id, AsientoEvento::where('asiento_id', $this->r['asientoIds'][1])->value('reservado_por_usuario_id'));
        Notification::assertSentTo($this->cliente, AvisoDePago::class, fn (AvisoDePago $n) => $n->tipo === 'reembolso');
        Notification::assertSentTo($this->admin, AvisoDePago::class, fn (AvisoDePago $n) => $n->tipo === 'alerta_pago');
        Notification::assertSentToTimes($this->cliente, AvisoDePago::class, 1);
        Mail::assertNothingQueued();
    }

    public function test_la_conciliacion_encuentra_el_pago_de_una_orden_cancelada(): void
    {
        $venta = $this->orden();
        $this->vencerYCancelar($venta);
        $this->r['evento']->update(['estatus' => 'finalizado']);
        $this->pagoMp($venta);

        $this->artisan('kikiitick:reconciliar-pagos-pendientes')->assertSuccessful();

        $this->assertSame('reembolsado', $venta->fresh()->estatus_pago);
        $this->assertSame('pago_tardio', Reembolso::firstOrFail()->motivo);
    }

    public function test_un_pago_sobre_un_apartado_vencido_no_entrega_boletos_si_la_venta_ya_cerro(): void
    {
        $venta = $this->orden();
        $this->travel(6)->minutes();            // venció el apartado; la limpieza aún no corre
        $this->r['evento']->update(['estatus' => 'finalizado']);
        $this->pagoMp($venta);
        $this->avisarWebhook(555)->assertOk();

        $this->assertSame('reembolsado', $venta->fresh()->estatus_pago);
        $this->assertSame(0, AsientoEvento::where('estado', '!=', 'disponible')->count());
    }

    public function test_un_reembolso_que_falla_queda_pendiente_y_se_reintenta(): void
    {
        $venta = $this->orden();
        $this->vencerYCancelar($venta);
        app(CompraService::class)->reservarAsientos(User::factory()->create(), $this->r['evento']->id, [$this->r['asientoIds'][0]]);
        $this->pagoMp($venta);
        $this->reembolsoFalla = true;

        $this->avisarWebhook(555)->assertOk();
        $this->assertSame('reembolso_pendiente', $venta->fresh()->estatus_pago, 'nunca «pagado» sin boleto');
        $this->assertSame(['pendiente', 1], [Reembolso::first()->estado, Reembolso::first()->intentos]);

        $this->reembolsoFalla = false;
        $this->artisan('kikiitick:reembolsos')->assertSuccessful();
        $this->artisan('kikiitick:reembolsos')->assertSuccessful();
        $this->assertSame('reembolsado', $venta->fresh()->estatus_pago);
        $this->assertCount(1, $this->reembolsosMp);
    }

    public function test_tras_diez_fallos_el_reembolso_pasa_a_revision_manual_y_se_puede_cerrar(): void
    {
        $venta = $this->orden();
        $this->vencerYCancelar($venta);
        $this->r['evento']->update(['estatus' => 'finalizado']);
        $this->pagoMp($venta);
        $this->reembolsoFalla = true;
        $this->avisarWebhook(555);
        for ($i = 0; $i < ReembolsoService::MAX_INTENTOS; $i++) {
            $this->artisan('kikiitick:reembolsos');
        }
        $r = Reembolso::firstOrFail();
        $this->assertSame(['manual', ReembolsoService::MAX_INTENTOS], [$r->estado, $r->intentos]);

        $this->artisan('kikiitick:reembolsos', ['--marcar-devuelto' => $r->id])->assertSuccessful();
        $this->assertSame('reembolsado', $venta->fresh()->estatus_pago);
    }

    public function test_un_segundo_cobro_de_la_misma_orden_se_reembolsa_sin_tocar_los_boletos(): void
    {
        $venta = $this->pagada(555);
        $this->pagoMp($venta, 556);
        $this->avisarWebhook(556)->assertOk();

        $this->assertSame('pagado', $venta->fresh()->estatus_pago);
        $this->assertSame('556', $this->reembolsosMp[0][0]);
        // El aviso de que ese segundo cobro ya se devolvió tampoco revoca nada.
        $this->pagoMp($venta, 556, 'refunded');
        $this->avisarWebhook(556)->assertOk();
        $this->assertSame('pagado', $venta->fresh()->estatus_pago);
        $this->assertSame(2, Acceso::where('venta_id', $venta->id)->where('estatus', 'pendiente')->count());
    }

    // ───────── A-04 ─────────

    public static function devoluciones(): array
    {
        return [
            'contracargo' => ['charged_back', 'contracargo'],
            'devolución' => ['refunded', 'reembolsado'],
            'anulación' => ['cancelled', 'reembolsado'],
        ];
    }

    #[DataProvider('devoluciones')]
    public function test_la_devolucion_revoca_los_boletos_la_puerta_los_rechaza_y_no_infla_indicadores(string $estadoMp, string $estatus): void
    {
        $venta = $this->pagada();
        $boleto = $venta->accesos->first();
        $ingresos = fn () => $this->actingAs($this->r['organizador'])->getJson('/api/organizador/dashboard')->json('financieros.ingresos_brutos');
        $this->assertEquals((float) $venta->monto_total, $ingresos());

        $this->pagoMp($venta, 555, $estadoMp);
        $this->avisarWebhook(555)->assertOk();
        $this->avisarWebhook(555)->assertOk();

        $this->assertSame($estatus, $venta->fresh()->estatus_pago);
        $this->assertSame(2, Acceso::where('venta_id', $venta->id)->where('estatus', 'revocado')->count());
        $this->escanear($boleto)->assertStatus(409)->assertJsonPath('resultado', 'revocado');
        $this->assertEquals(0, $ingresos());
        $this->assertSame(0, AsientoEvento::where('estado', '!=', 'disponible')->count(), 'las butacas vuelven a la venta');
        $this->assertSame(1, AuditoriaEvento::where('categoria', 'pagos')->where('accion', 'like', '%boletos revocados')->count());
        Notification::assertSentToTimes($this->admin, AvisoDePago::class, 1);
        $this->assertSame([], $this->reembolsosMp, 'el dinero ya salió: no se vuelve a reembolsar');
    }

    public function test_si_alguien_ya_entro_la_butaca_no_se_revende(): void
    {
        $venta = $this->pagada();
        $this->escanear($venta->accesos->first())->assertOk();
        $this->pagoMp($venta, 555, 'charged_back');
        $this->avisarWebhook(555);

        $this->assertSame(2, AsientoEvento::where('estado', 'vendido')->count());
    }

    public function test_la_conciliacion_detecta_el_contracargo_aunque_se_pierda_el_aviso(): void
    {
        $venta = $this->pagada();
        $this->pagoMp($venta, 555, 'charged_back');
        $this->artisan('kikiitick:reconciliar-pagos-pendientes')->assertSuccessful();

        $this->assertSame('contracargo', $venta->fresh()->estatus_pago);
    }

    public function test_las_ordenes_sin_id_de_pago_guardado_tambien_se_revierten(): void
    {
        $venta = $this->pagada();
        $venta->update(['pago_id' => null]);
        $this->pagoMp($venta, 555, 'refunded');
        $this->artisan('kikiitick:reconciliar-pagos-pendientes')->assertSuccessful();

        $this->assertSame('reembolsado', $venta->fresh()->estatus_pago);
    }

    public function test_un_pago_ajeno_o_un_intento_anulado_no_revocan_nada(): void
    {
        $venta = $this->pagada(555);
        $this->pagoMp($venta, 777, 'cancelled');
        $this->avisarWebhook(777)->assertOk();
        $this->assertSame('pagado', $venta->fresh()->estatus_pago);

        $pendiente = $this->orden('tarjeta', User::factory()->create(), [2]);
        $this->pagoMp($pendiente, 888, 'cancelled');
        $this->avisarWebhook(888)->assertOk();
        $this->assertSame('pendiente', $pendiente->fresh()->estatus_pago);
    }
}
