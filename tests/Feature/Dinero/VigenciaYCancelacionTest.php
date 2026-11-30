<?php

namespace Tests\Feature\Dinero;

use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\Reembolso;
use App\Models\Suscripcion;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\AvisoDePago;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\SimulaMercadoPago;
use Tests\TestCase;

/** A-05 (vigencia del evento), M-09 (suscripción) y M-01 (cancelación con reembolsos). */
class VigenciaYCancelacionTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase, SimulaMercadoPago;

    private array $r;

    private Evento $evento;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        $this->simularMercadoPago();
        $this->r = $this->crearEventoVendible(2, 4, 300, 10);
        $this->evento = $this->r['evento'];
        $this->cliente = User::factory()->create(['telefono_verificado_at' => now()]);
    }

    /** Fecha como la guarda el sistema: hora local del recinto. */
    private function local(int $minutos): string
    {
        return now(config('kikitick.zona_horaria_eventos'))->addMinutes($minutos)->format('Y-m-d H:i:s');
    }

    private function cajero(): User
    {
        $caja = Taquilla::create(['teatro_id' => $this->r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);

        return User::factory()->create(['rol' => 'vendedor', 'organizador_padre_id' => $this->r['organizador']->id, 'taquilla_id' => $caja->id]);
    }

    private function venderEnLinea(array $butacas, int $pagoId, ?User $u = null, bool $pagar = true): Venta
    {
        $u ??= $this->cliente;
        $ids = array_map(fn ($i) => $this->r['asientoIds'][$i], $butacas);
        $svc = app(CompraService::class);
        $svc->reservarAsientos($u, $this->evento->id, $ids);
        $v = $svc->procesarCompra($u, $this->evento->id, $ids);
        if ($pagar) {
            $this->pagoMp($v, $pagoId);
            $svc->confirmarPagoAprobado($v, (string) $pagoId);
        }

        return $v->fresh();
    }

    private function cancelar(?User $quien = null, array $datos = ['motivo' => 'Se canceló la gira'])
    {
        return $this->actingAs($quien ?? $this->r['organizador'])->postJson("/api/organizador/eventos/{$this->evento->id}/cancelar", $datos);
    }

    // ───────── A-05 ─────────

    public function test_la_venta_cierra_a_la_hora_local_de_la_funcion(): void
    {
        $this->evento->update(['fecha_hora' => $this->local(1)]);
        $cuerpo = ['evento_id' => $this->evento->id, 'asiento_ids' => [$this->r['asientoIds'][0]]];
        $this->actingAs($this->cliente)->postJson('/api/boletos/reservar', $cuerpo)->assertOk();
        $this->getJson('/api/eventos')->assertJsonCount(1);

        $this->travel(2)->minutes();

        $this->actingAs($this->cliente)->postJson('/api/boletos/reservar', $cuerpo)->assertStatus(422);
        $this->actingAs($this->cliente)->postJson('/api/boletos/comprar', $cuerpo)->assertStatus(422);
        $this->actingAs($this->cajero())->postJson('/api/boletos/comprar-pos', ['evento_id' => $this->evento->id, 'asiento_ids' => [$this->r['asientoIds'][1]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'mostrador@example.com'])->assertStatus(422);
        $this->assertSame(0, Venta::count());
        $this->getJson('/api/eventos')->assertJsonCount(0);
        $this->getJson("/api/eventos/{$this->evento->id}")->assertNotFound();
        $this->getJson("/api/eventos/{$this->evento->id}/mapa")->assertNotFound();
        $this->actingAs($this->r['organizador'])->getJson('/api/pos/contexto')->assertJsonCount(0, 'eventos');
    }

    public function test_el_comando_finaliza_solo_los_eventos_que_ya_terminaron(): void
    {
        $this->evento->update(['fecha_hora' => $this->local(-60), 'duracion_minutos' => 120]);
        $this->artisan('kikiitick:finalizar-eventos-vencidos')->assertSuccessful();
        $this->assertSame('activo', $this->evento->fresh()->estatus, 'la puerta sigue abierta durante la función');

        $this->travel(8)->hours();
        $this->artisan('kikiitick:finalizar-eventos-vencidos')->assertSuccessful();
        $this->assertSame('finalizado', $this->evento->fresh()->estatus);
    }

    public function test_no_se_publica_ni_reactiva_en_el_pasado_y_se_puede_reactivar_con_fecha_nueva(): void
    {
        $this->evento->update(['estatus' => 'finalizado', 'fecha_hora' => $this->local(-600)]);
        $org = $this->r['organizador'];
        $id = $this->evento->id;

        $this->actingAs($org)->patchJson("/api/organizador/eventos/{$id}/estatus", ['estatus' => 'activo'])->assertStatus(422);
        $this->actingAs($org)->postJson("/api/organizador/eventos/{$id}/publicar")->assertStatus(422);

        $datos = ['teatro_id' => $this->r['teatro']->id, 'titulo' => 'Nueva fecha', 'categoria' => 'Concierto', 'fecha_hora' => $this->local(4000), 'estatus' => 'activo'];
        $this->actingAs($org)->putJson("/api/organizador/eventos/{$id}", $datos)->assertOk();
        $this->assertSame('activo', $this->evento->fresh()->estatus);
        $this->actingAs($org)->putJson("/api/organizador/eventos/{$id}", ['fecha_hora' => $this->local(-60)] + $datos)->assertStatus(422);
    }

    public function test_crear_un_evento_valida_la_hora_local_del_recinto(): void
    {
        $org = $this->r['organizador'];
        $datos = ['teatro_id' => $this->r['teatro']->id, 'titulo' => 'Hoy', 'categoria' => 'Concierto'];
        $this->actingAs($org)->postJson('/api/organizador/eventos', $datos + ['fecha_hora' => $this->local(-5)])->assertStatus(422)->assertJsonValidationErrors('fecha_hora');
        $this->actingAs($org)->postJson('/api/organizador/eventos', $datos + ['fecha_hora' => $this->local(60)])->assertCreated();
    }

    // ───────── M-09 ─────────

    public static function suscripciones(): array
    {
        return ['sin suscripción' => [null], 'vencida' => ['vencida']];
    }

    #[DataProvider('suscripciones')]
    public function test_sin_suscripcion_vigente_no_se_activa_ni_se_reactiva(?string $caso): void
    {
        $this->evento->update(['estatus' => 'borrador']);
        $caso === null
            ? Suscripcion::query()->delete()
            : Suscripcion::query()->update(['estatus' => 'vencida', 'vigente_hasta' => today()->subDay()]);
        $id = $this->evento->id;

        foreach ([$this->r['organizador'], User::factory()->create(['rol' => 'admin'])] as $quien) {
            $this->actingAs($quien)->patchJson("/api/organizador/eventos/{$id}/estatus", ['estatus' => 'activo'])->assertStatus(422);
            $this->actingAs($quien)->postJson("/api/organizador/eventos/{$id}/publicar")->assertStatus(422);
            $this->actingAs($quien)->putJson("/api/organizador/eventos/{$id}", ['teatro_id' => $this->r['teatro']->id, 'titulo' => 'X', 'categoria' => 'Concierto', 'fecha_hora' => $this->local(5000), 'estatus' => 'activo'])->assertStatus(422);
        }
        $this->actingAs($this->r['organizador'])->postJson('/api/organizador/eventos', ['teatro_id' => $this->r['teatro']->id, 'titulo' => 'Y', 'categoria' => 'Concierto', 'fecha_hora' => $this->local(5000)])->assertStatus(422);
        $this->actingAs($this->r['organizador'])->getJson("/api/organizador/eventos/{$id}/checklist")->assertJsonPath('publicable', false);
        $this->assertSame('borrador', $this->evento->fresh()->estatus);

        $this->suscripcionVigente($this->r['organizador']);
        $this->actingAs($this->r['organizador'])->patchJson("/api/organizador/eventos/{$id}/estatus", ['estatus' => 'activo'])->assertOk();
    }

    // ───────── M-01 ─────────

    public function test_cancelar_detiene_la_venta_revoca_reembolsa_y_avisa(): void
    {
        $enLinea = $this->venderEnLinea([0, 1], 555);
        $pendiente = $this->venderEnLinea([2], 600, User::factory()->create(), pagar: false);
        $cajero = $this->cajero();
        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $this->evento->id, 'asiento_ids' => [$this->r['asientoIds'][3]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'mostrador@example.com'])->assertCreated();
        $mostrador = Venta::where('vendido_por_usuario_id', $cajero->id)->firstOrFail();
        $boleto = $enLinea->accesos->first();

        $this->cancelar()->assertOk()->assertJsonPath('resumen', ['ordenes_reembolso' => 1, 'reembolsos_mostrador' => 1, 'ordenes_pendientes_canceladas' => 1, 'boletos_revocados' => 3]);

        $this->assertSame('cancelado', $this->evento->fresh()->estatus);
        $this->assertSame(['reembolsado', 'reembolso_pendiente', 'cancelado'], [$enLinea->fresh()->estatus_pago, $mostrador->fresh()->estatus_pago, $pendiente->fresh()->estatus_pago]);
        $this->assertSame([['555', 'kt-reembolso-'.Reembolso::where('venta_id', $enLinea->id)->value('id')]], $this->reembolsosMp);
        $this->assertSame(['taquilla', 'manual'], [Reembolso::where('venta_id', $mostrador->id)->value('metodo'), Reembolso::where('venta_id', $mostrador->id)->value('estado')]);
        $this->assertSame(0, Acceso::where('estatus', '!=', 'revocado')->count());
        $this->assertSame(0, AsientoEvento::where('estado', '!=', 'disponible')->count());

        Notification::assertSentTo($this->cliente, AvisoDePago::class, fn (AvisoDePago $n) => $n->tipo === 'evento_cancelado' && str_contains($n->mensaje, '620.00'));
        Notification::assertSentToTimes($this->cliente, AvisoDePago::class, 1);
        Notification::assertSentTo(User::find($pendiente->usuario_id), AvisoDePago::class);
        Notification::assertSentTo(new AnonymousNotifiable, AvisoDePago::class, fn ($n, $c, $destino) => $destino->routes['mail'] === 'mostrador@example.com');

        // Ni venta, ni cartelera, ni puerta, ni vuelta atrás.
        $this->getJson('/api/eventos')->assertJsonCount(0);
        $this->actingAs($this->cliente)->postJson('/api/boletos/reservar', ['evento_id' => $this->evento->id, 'asiento_ids' => [$this->r['asientoIds'][0]]])->assertStatus(422);
        $this->actingAs($this->r['organizador'])->postJson('/api/accesos/validar', ['codigo' => $boleto->token_qr])->assertStatus(409);
        $this->actingAs($this->r['organizador'])->patchJson("/api/organizador/eventos/{$this->evento->id}/estatus", ['estatus' => 'activo'])->assertStatus(409);
        $this->actingAs($this->r['organizador'])->postJson("/api/organizador/eventos/{$this->evento->id}/publicar")->assertStatus(422);
        $this->cancelar()->assertStatus(409);
        $this->assertCount(1, $this->reembolsosMp);
        $this->actingAs($this->cliente)->getJson('/api/mis-boletos')->assertJsonPath('0.estatus_pago', 'reembolsado')->assertJsonMissingPath('0.boletos.0.token_qr');

        // El efectivo sigue en la caja hasta que se devuelve en mostrador.
        $efectivo = fn () => $this->actingAs($cajero)->getJson('/api/pos/mis-ventas-hoy')->json('efectivo');
        $this->assertEquals(300, $efectivo());
        $this->artisan('kikiitick:reembolsos', ['--marcar-devuelto' => Reembolso::where('venta_id', $mostrador->id)->value('id')]);
        $this->assertEquals(0, $efectivo());
        $this->assertEquals(0, $this->actingAs($this->r['organizador'])->getJson('/api/organizador/dashboard')->json('financieros.ingresos_brutos'));
    }

    public function test_pagar_una_orden_de_un_evento_cancelado_se_reembolsa(): void
    {
        $pendiente = $this->venderEnLinea([0], 700, pagar: false);
        $this->cancelar()->assertOk();
        $this->pagoMp($pendiente, 700);
        $this->avisarWebhook(700)->assertOk();

        $this->assertSame('reembolsado', $pendiente->fresh()->estatus_pago);
        $this->assertSame('700', $this->reembolsosMp[0][0]);
    }

    public function test_una_venta_antigua_sin_id_de_pago_se_localiza_o_queda_para_revision(): void
    {
        $conPago = $this->venderEnLinea([0], 801);
        $sinPago = $this->venderEnLinea([1], 802, User::factory()->create());
        $conPago->update(['pago_id' => null]);
        $sinPago->update(['pago_id' => null]);
        unset($this->pagosMp[802]);

        $this->cancelar()->assertOk();

        $this->assertSame('reembolsado', $conPago->fresh()->estatus_pago);
        $this->assertSame('reembolso_pendiente', $sinPago->fresh()->estatus_pago);
        $this->assertSame('manual', Reembolso::where('venta_id', $sinPago->id)->value('estado'));
    }

    public function test_solo_el_dueno_o_un_admin_cancelan_y_con_motivo(): void
    {
        $this->cancelar(User::factory()->organizador()->create())->assertNotFound();
        $this->cancelar($this->cliente)->assertForbidden();
        $this->cancelar(datos: [])->assertStatus(422);
        $this->assertSame('activo', $this->evento->fresh()->estatus);
        $this->cancelar(User::factory()->create(['rol' => 'admin']))->assertOk();
    }

    public function test_una_funcion_terminada_no_se_cancela(): void
    {
        $this->evento->update(['fecha_hora' => $this->local(-3000)]);
        $this->cancelar()->assertStatus(422);
    }
}
