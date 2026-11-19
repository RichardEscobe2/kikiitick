<?php

namespace Tests\Feature;

use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * KPIs consolidados del dashboard del organizador (`GET /api/organizador/dashboard`): financieros,
 * pérdidas/mermas, recintos y ocupación, y rendimiento de personal/taquillas — siempre limitados a
 * los recintos del organizador y filtrables por rango de fechas, recinto y evento.
 *
 * Escenario (Organizador A, evento 1 de 6 butacas a $100 + $10 de comisión, en el recinto 1):
 *  - venta online pagada de 2 boletos ($220) · venta de taquilla de 1 boleto ($100: sin comisión, R-01) por el cajero
 *  - orden online de 3 boletos que se cancela por abandono ($330 perdidos)
 *  - 1 reserva que venció sin concretarse
 *  - 1 boleto validado por el cajero y 1 por el organizador
 *  - evento 2 (recinto 2, $50) finalizado con sus 6 butacas sin vender ($300 de aforo no vendido)
 * El organizador B tiene su propio evento con una venta que NUNCA debe aparecer en los KPIs de A.
 */
class DashboardKpisOrganizadorTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private User $org;

    private User $cajero;

    private User $acceso;

    private Taquilla $taquilla;

    private array $r1;

    private array $r2;

    private array $rOtro;

    private CompraService $compra;

    protected function setUp(): void
    {
        parent::setUp();
        $this->compra = app(CompraService::class);

        $this->r1 = $this->crearEventoVendible(2, 3, 100, 10);
        $this->org = $this->r1['organizador'];
        $this->taquilla = Taquilla::create(['teatro_id' => $this->r1['teatro']->id, 'nombre' => 'Caja 1', 'activa' => true]);
        $this->cajero = User::factory()->create(['rol' => 'vendedor', 'organizador_padre_id' => $this->org->id, 'taquilla_id' => $this->taquilla->id]);
        $this->acceso = User::factory()->acceso()->create(['organizador_padre_id' => $this->org->id]);

        // Evento 2: otro recinto del mismo organizador, ya finalizado y sin ventas.
        $this->r2 = $this->crearEventoVendible(2, 3, 50, 0, $this->org, 'Balcon');
        $this->r2['evento']->update(['estatus' => 'finalizado', 'fecha_hora' => now()->addDays(6)]);

        // Otro organizador con una venta propia.
        $this->rOtro = $this->crearEventoVendible(2, 3, 999, 99);
        $this->vender($this->rOtro, 1);

        $this->escenario();
    }

    private function vender(array $r, int $boletos, ?User $cajero = null, bool $pagar = true)
    {
        // Toma las siguientes butacas realmente libres del evento (sin reserva ni venta).
        $libres = AsientoEvento::where('evento_id', $r['evento']->id)->where('estado', 'disponible')->whereNull('reservado_hasta')
            ->orderBy('id')->pluck('asiento_id')->all();
        $ids = array_slice($libres, 0, $boletos);

        if ($cajero) {
            return $this->compra->comprarEnTaquilla($cajero, $r['evento']->id, $ids, 'efectivo');
        }
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $r['evento']->id, $ids);
        $venta = $this->compra->procesarCompra($cliente, $r['evento']->id, $ids, 'tarjeta');
        if ($pagar) {
            $this->compra->confirmarPagoAprobado($venta);
        }

        return $venta;
    }

    private function escenario(): void
    {
        $online = $this->vender($this->r1, 2);
        $pos = $this->vender($this->r1, 1, $this->cajero);
        $abandonada = $this->vender($this->r1, 3, null, false);
        $this->compra->cancelarVentaPendiente($abandonada);

        // Una reserva vencida: la libera la siguiente reserva del evento y suma 1 al contador de mermas.
        $c = User::factory()->create();
        $this->compra->reservarAsientos($c, $this->r1['evento']->id, [$this->r1['asientoIds'][5]]);
        AsientoEvento::where('asiento_id', $this->r1['asientoIds'][5])->where('evento_id', $this->r1['evento']->id)->update(['reservado_hasta' => now()->subMinute()]);
        $this->compra->reservarAsientos(User::factory()->create(), $this->r1['evento']->id, [$this->r1['asientoIds'][4]]);

        // Validaciones: el personal de acceso escanea un boleto online; el organizador, el de taquilla.
        $this->actingAs($this->acceso)->postJson('/api/accesos/validar', ['codigo' => Acceso::where('venta_id', $online->id)->value('token_qr')])->assertOk();
        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => Acceso::where('venta_id', $pos->id)->value('token_qr')])->assertOk();
    }

    private function kpis(array $query = [], ?User $como = null): TestResponse
    {
        return $this->actingAs($como ?? $this->org)->getJson('/api/organizador/dashboard'.($query ? '?'.http_build_query($query) : ''));
    }

    // ───────────── 1. Financieros ─────────────

    public function test_kpis_financieros_ingresos_comisiones_neto_ticket_promedio_y_canales(): void
    {
        $this->kpis()->assertOk()
            ->assertJsonPath('financieros.ordenes', 2)
            ->assertJsonPath('financieros.boletos', 3)
            ->assertJsonPath('financieros.ingresos_brutos', 320)        // 220 + 100 (la taquilla no cobra comisión, R-01)
            ->assertJsonPath('financieros.comisiones_plataforma', 20)   // solo las 2 online: 2×10; la taquilla = 0
            ->assertJsonPath('financieros.ingreso_neto', 300)
            ->assertJsonPath('financieros.ticket_promedio', 160)        // 320 / 2 órdenes
            ->assertJsonPath('financieros.boleto_promedio', 100)        // 300 / 3 boletos
            ->assertJsonPath('financieros.canales.online.ordenes', 1)
            ->assertJsonPath('financieros.canales.online.boletos', 2)
            ->assertJsonPath('financieros.canales.online.total', 220)
            ->assertJsonPath('financieros.canales.taquilla.ordenes', 1)
            ->assertJsonPath('financieros.canales.taquilla.boletos', 1)
            ->assertJsonPath('financieros.canales.taquilla.total', 100);
    }

    public function test_los_kpis_solo_incluyen_los_recintos_del_organizador_y_el_admin_ve_todo(): void
    {
        $this->kpis()->assertJsonPath('financieros.ingresos_brutos', 320);             // la venta de $1,098 del otro organizador no entra

        $otro = $this->rOtro['organizador'];
        $this->kpis([], $otro)->assertOk()->assertJsonPath('financieros.ingresos_brutos', 1098)->assertJsonPath('financieros.ordenes', 1);

        $this->kpis([], User::factory()->admin()->create())->assertOk()->assertJsonPath('financieros.ingresos_brutos', 320 + 1098);

        $this->kpis([], User::factory()->create())->assertStatus(403);                 // un cliente no accede
    }

    public function test_un_invitado_no_accede_a_los_kpis(): void
    {
        auth()->forgetGuards();   // el escenario de setUp dejó una sesión de prueba abierta
        $this->getJson('/api/organizador/dashboard')->assertStatus(401);
    }

    public function test_filtra_por_rango_de_fechas_evento_y_recinto(): void
    {
        // Fuera del rango de ventas (mañana en adelante): sin ingresos.
        $this->kpis(['desde' => now()->addDay()->toDateString()])->assertOk()
            ->assertJsonPath('financieros.ingresos_brutos', 0)->assertJsonPath('financieros.ordenes', 0)
            ->assertJsonPath('financieros.ticket_promedio', 0);
        // Rango que contiene hoy: igual que sin filtro.
        $this->kpis(['desde' => now()->toDateString(), 'hasta' => now()->toDateString()])->assertJsonPath('financieros.ingresos_brutos', 320);

        // Por evento: el evento 2 no vendió nada; el evento 1 concentra todo.
        $this->kpis(['evento_id' => $this->r2['evento']->id])->assertOk()
            ->assertJsonPath('financieros.ingresos_brutos', 0)->assertJsonCount(1, 'ocupacion.por_evento');
        $this->kpis(['evento_id' => $this->r1['evento']->id])->assertJsonPath('financieros.ingresos_brutos', 320);

        // Por recinto.
        $this->kpis(['teatro_id' => $this->r1['teatro']->id])->assertJsonPath('financieros.ingresos_brutos', 320)->assertJsonCount(1, 'ocupacion.por_recinto');

        // El inventario se filtra por la fecha del evento: hasta mañana no entra ningún evento (están a 5 y 6 días).
        $this->kpis(['hasta' => now()->addDay()->toDateString()])->assertJsonCount(0, 'ocupacion.por_evento')->assertJsonPath('financieros.ingresos_brutos', 320);

        // Recinto o evento ajenos → 404; fechas invertidas → 422.
        $this->kpis(['teatro_id' => $this->rOtro['teatro']->id])->assertNotFound();
        $this->kpis(['evento_id' => $this->rOtro['evento']->id])->assertNotFound();
        $this->kpis(['desde' => '2026-12-31', 'hasta' => '2026-01-01'])->assertStatus(422);
    }

    // ───────────── 2. Pérdidas / mermas ─────────────

    public function test_kpis_de_perdidas_cancelaciones_reservas_expiradas_y_aforo_no_vendido(): void
    {
        $this->kpis()->assertOk()
            ->assertJsonPath('perdidas.ventas_canceladas.ordenes', 1)
            ->assertJsonPath('perdidas.ventas_canceladas.boletos', 3)
            ->assertJsonPath('perdidas.ventas_canceladas.monto', 330)
            ->assertJsonPath('perdidas.ventas_fallidas.ordenes', 0)
            ->assertJsonPath('perdidas.reservas_expiradas.liberadas', 1)
            ->assertJsonPath('perdidas.reservas_expiradas.total', 1)
            ->assertJsonPath('perdidas.aforo_no_vendido.eventos_finalizados', 1)
            ->assertJsonPath('perdidas.aforo_no_vendido.boletos', 6)
            ->assertJsonPath('perdidas.aforo_no_vendido.monto_potencial', 300)   // 6 butacas × $50
            ->assertJsonPath('perdidas.costo_oportunidad_total', 630);           // 330 canceladas + 300 sin vender
    }

    public function test_una_reserva_vencida_aun_sin_liberar_cuenta_como_merma_y_las_ventas_fallidas_se_reportan(): void
    {
        $libre = $this->r1['asientoIds'][3];
        $this->compra->reservarAsientos(User::factory()->create(), $this->r1['evento']->id, [$libre]);
        AsientoEvento::where('evento_id', $this->r1['evento']->id)->where('asiento_id', $libre)->update(['reservado_hasta' => now()->subMinutes(2)]);
        DB::table('ventas')->where('estatus_pago', 'cancelado')->limit(1)->update(['estatus_pago' => 'fallido']);

        $this->kpis()->assertOk()
            ->assertJsonPath('perdidas.reservas_expiradas.liberadas', 1)
            ->assertJsonPath('perdidas.reservas_expiradas.vencidas_sin_liberar', 1)
            ->assertJsonPath('perdidas.reservas_expiradas.total', 2)
            ->assertJsonPath('perdidas.ventas_canceladas.ordenes', 0)
            ->assertJsonPath('perdidas.ventas_fallidas.ordenes', 1)
            ->assertJsonPath('perdidas.ventas_fallidas.monto', 330);
    }

    // ───────────── 3. Recintos y ocupación ─────────────

    public function test_ocupacion_por_recinto_y_por_evento_con_estatus_de_los_recintos(): void
    {
        $res = $this->kpis()->assertOk()
            ->assertJsonPath('ocupacion.capacidad_publicada', 12)
            ->assertJsonPath('ocupacion.vendidos', 3)
            ->assertJsonPath('ocupacion.tasa_global', 25)               // 3 / 12
            ->assertJsonCount(2, 'ocupacion.por_evento')
            ->assertJsonCount(2, 'ocupacion.por_recinto');

        $e1 = collect($res->json('ocupacion.por_evento'))->firstWhere('evento_id', $this->r1['evento']->id);
        // 6 butacas: 3 vendidas, 1 reserva vigente (butaca 4) y 2 libres.
        $this->assertSame([6, 3, 1, 2, 50.0], [$e1['capacidad_publicada'], $e1['vendidos'], $e1['reservados'], $e1['disponibles'], (float) $e1['tasa_ocupacion']]);

        $recintos = collect($res->json('ocupacion.por_recinto'));
        $rec1 = $recintos->firstWhere('teatro_id', $this->r1['teatro']->id);
        $rec2 = $recintos->firstWhere('teatro_id', $this->r2['teatro']->id);
        $this->assertSame([6, 3, 50.0, 'activo', 'publicado', 1], [$rec1['capacidad_publicada'], $rec1['vendidos'], (float) $rec1['tasa_ocupacion'], $rec1['estatus'], $rec1['layout_activo']['estado'], $rec1['eventos']]);
        $this->assertSame([6, 0, 0.0], [$rec2['capacidad_publicada'], $rec2['vendidos'], (float) $rec2['tasa_ocupacion']]);
    }

    public function test_la_capacidad_publicada_excluye_butacas_sin_zona_o_sin_tarifa(): void
    {
        AsientoEvento::where('evento_id', $this->r2['evento']->id)->whereIn('asiento_id', array_slice($this->r2['asientoIds'], 0, 2))->update(['zona_evento_id' => null]);

        $e2 = collect($this->kpis()->json('ocupacion.por_evento'))->firstWhere('evento_id', $this->r2['evento']->id);
        $this->assertSame(4, $e2['capacidad_publicada']);
        // Y el aforo no vendido tampoco cuenta butacas sin tarifa: 4 × $50.
        $this->kpis()->assertJsonPath('perdidas.aforo_no_vendido.boletos', 4)->assertJsonPath('perdidas.aforo_no_vendido.monto_potencial', 200);
    }

    // ───────────── 4. Personal y taquillas ─────────────

    public function test_rendimiento_de_ventas_y_validaciones_por_vendedor_y_por_taquilla(): void
    {
        $res = $this->kpis()->assertOk();

        $this->assertCount(1, $res->json('personal.vendedores'));
        $v = $res->json('personal.vendedores.0');
        $this->assertSame(
            [$this->cajero->id, 'Caja 1', 1, 1, 100.0, 0, true], // el cajero vende; ya no valida (R-02)
            [$v['vendedor_id'], $v['taquilla'], $v['ventas'], $v['boletos'], (float) $v['monto_vendido'], $v['validaciones'], $v['activo']]
        );

        $this->assertCount(1, $res->json('personal.taquillas'));
        $t = $res->json('personal.taquillas.0');
        $this->assertSame(
            [$this->taquilla->id, 1, 1, 100.0, 0],
            [$t['taquilla_id'], $t['ventas'], $t['boletos'], (float) $t['monto_vendido'], $t['validaciones']]
        );

        // Las validaciones de puerta se atribuyen al personal de acceso.
        $this->assertCount(1, $res->json('personal.acceso'));
        $a = $res->json('personal.acceso.0');
        $this->assertSame([$this->acceso->id, 1, true], [$a['usuario_id'], $a['validaciones'], $a['activo']]);
    }

    public function test_el_personal_se_limita_al_organizador_y_respeta_el_rango_de_fechas(): void
    {
        // Un cajero de otro organizador no aparece.
        User::factory()->create(['rol' => 'vendedor', 'organizador_padre_id' => $this->rOtro['organizador']->id]);
        $this->assertCount(1, $this->kpis()->json('personal.vendedores'));

        // Fuera del rango de fechas no hay ventas ni validaciones, pero el personal sigue listado.
        $v = $this->kpis(['desde' => now()->addDay()->toDateString()])->json('personal.vendedores.0');
        $this->assertSame([0, 0, 0.0, 0], [$v['ventas'], $v['boletos'], (float) $v['monto_vendido'], $v['validaciones']]);
    }

    public function test_un_cajero_eliminado_conserva_su_historial_y_aparece_inactivo(): void
    {
        $this->cajero->delete();

        $v = $this->kpis()->json('personal.vendedores.0');
        $this->assertSame([false, 1, 100.0], [$v['activo'], $v['ventas'], (float) $v['monto_vendido']]);
    }

    // ───────────── Soporte en BD ─────────────

    public function test_la_venta_de_taquilla_registra_vendedor_y_caja_y_la_validacion_registra_quien_escaneo(): void
    {
        $pos = Venta::whereNotNull('vendido_por_usuario_id')->where('evento_id', $this->r1['evento']->id)->firstOrFail();
        $this->assertSame([$this->cajero->id, $this->taquilla->id], [$pos->vendido_por_usuario_id, $pos->taquilla_id]);

        $validados = Acceso::where('estatus', 'validado')->whereHas('venta', fn ($q) => $q->where('evento_id', $this->r1['evento']->id))->get();
        $this->assertEqualsCanonicalizing([$this->acceso->id, $this->org->id], $validados->pluck('validado_por_usuario_id')->all());
    }

    public function test_el_endpoint_por_evento_sigue_funcionando(): void
    {
        $this->actingAs($this->org)->getJson("/api/organizador/eventos/{$this->r1['evento']->id}/dashboard")->assertOk()
            ->assertJsonPath('ingresos.brutos', 320);
    }
}
