<?php

namespace Tests\Feature;

use App\Models\Acceso;
use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\User;
use App\Models\ZonaEvento;
use App\Services\AccesoSeguridad;
use App\Services\CompraService;
use App\Services\EventoComercialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Control de acceso en puerta (validar QR con firma HMAC), dashboard del organizador sobre los
 * snapshots reales de venta, y cambio rápido de estatus del evento.
 */
class AccesoYDashboardTest extends TestCase
{
    use RefreshDatabase, CreaEventosModeloNuevo;

    private User $org;
    private Evento $evento;
    private ZonaEvento $zona;
    /** @var array<int,int> */
    private array $libres;
    private CompraService $compra;

    protected function setUp(): void
    {
        parent::setUp();
        $r = $this->crearEventoVendible(2, 3, 100, 10); // 6 butacas, $100 + $10 de comisión
        $this->org = $r['organizador'];
        $this->evento = $r['evento'];
        $this->zona = $r['zona'];
        $this->libres = $r['asientoIds'];
        $this->compra = app(CompraService::class);
    }

    /**
     * Crea una venta REAL con el flujo de compra: online ('pagado' o 'pendiente') o de taquilla.
     * Toma las siguientes butacas libres del evento.
     */
    private function venta(string $estatusPago = 'pagado', int $boletos = 2, ?User $vendedor = null, string $estatusAcceso = 'pendiente'): array
    {
        $ids = array_splice($this->libres, 0, $boletos);

        if ($vendedor) {
            $venta = $this->compra->comprarEnTaquilla($vendedor, $this->evento->id, $ids, 'efectivo');
        } else {
            $cliente = User::factory()->create();
            $this->compra->reservarAsientos($cliente, $this->evento->id, $ids);
            $venta = $this->compra->procesarCompra($cliente, $this->evento->id, $ids, 'tarjeta');
            if ($estatusPago === 'pagado') {
                $this->compra->confirmarPagoAprobado($venta);
            }
        }

        Acceso::where('venta_id', $venta->id)->update(['estatus' => $estatusAcceso]);

        return [$venta->fresh(), Acceso::where('venta_id', $venta->id)->orderBy('id')->get()->all()];
    }

    // ───────────────────────── Escáner de puerta ─────────────────────────

    public function test_valida_un_boleto_pagado_y_lo_marca_como_validado(): void
    {
        [, [$a]] = $this->venta();

        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $a->token_qr])
            ->assertOk()->assertJsonPath('resultado', 'valido')->assertJsonPath('boleto.zona', 'General');

        $this->assertSame('validado', $a->fresh()->estatus);
        $this->assertNotNull($a->fresh()->escaneado_at);
    }

    public function test_la_validacion_registra_quien_escaneo_el_boleto(): void
    {
        [, [$a]] = $this->venta();
        $puerta = User::factory()->acceso()->create(['organizador_padre_id' => $this->org->id]);

        $this->actingAs($puerta)->postJson('/api/accesos/validar', ['codigo' => $a->token_qr])->assertOk();

        $this->assertSame($puerta->id, $a->fresh()->validado_por_usuario_id);
    }

    public function test_segundo_escaneo_del_mismo_boleto_es_rechazado(): void
    {
        [, [$a]] = $this->venta();
        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $a->token_qr])->assertOk();

        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $a->token_qr])
            ->assertStatus(409)->assertJsonPath('resultado', 'ya_utilizado');
    }

    public function test_rechaza_boletos_de_venta_no_pagada_revocados_o_inexistentes(): void
    {
        [, [$pend]] = $this->venta('pendiente', 1);
        [, [$rev]] = $this->venta('pagado', 1, null, 'revocado');

        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $pend->token_qr])
            ->assertStatus(409)->assertJsonPath('resultado', 'no_pagado');
        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $rev->token_qr])
            ->assertStatus(409)->assertJsonPath('resultado', 'revocado');
        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => 'no-existe'])
            ->assertStatus(404)->assertJsonPath('resultado', 'invalido');
    }

    public function test_rechaza_si_el_evento_no_esta_activo_o_es_otro_evento(): void
    {
        [, [$a]] = $this->venta('pagado', 1);

        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $a->token_qr, 'evento_id' => $this->evento->id + 99])
            ->assertStatus(422)->assertJsonPath('resultado', 'otro_evento');

        $this->evento->update(['estatus' => 'finalizado']);
        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $a->token_qr])
            ->assertStatus(409)->assertJsonPath('resultado', 'evento_inactivo');
    }

    public function test_permisos_del_escaner_por_rol(): void
    {
        [, [$a]] = $this->venta('pagado', 1);
        $url = '/api/accesos/validar';

        $this->actingAs(User::factory()->create())->postJson($url, ['codigo' => $a->token_qr])->assertForbidden(); // cliente
        $this->actingAs(User::factory()->organizador()->create())->postJson($url, ['codigo' => $a->token_qr])->assertForbidden(); // organizador ajeno

        $cajero = User::factory()->create(['rol' => 'vendedor', 'organizador_padre_id' => $this->org->id]);
        $this->actingAs($cajero)->postJson($url, ['codigo' => $a->token_qr])->assertForbidden(); // el cajero vende, no valida (R-02)

        $puerta = User::factory()->acceso()->create(['organizador_padre_id' => $this->org->id]);
        $this->actingAs($puerta)->postJson($url, ['codigo' => $a->token_qr])->assertOk(); // personal de acceso del dueño

        [, [$b]] = $this->venta('pagado', 1);
        $puertaAjena = User::factory()->acceso()->create(['organizador_padre_id' => User::factory()->organizador()->create()->id]);
        $this->actingAs($puertaAjena)->postJson($url, ['codigo' => $b->token_qr])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->postJson($url, ['codigo' => $b->token_qr])->assertOk();
    }

    public function test_sin_sesion_no_puede_validar(): void
    {
        $this->postJson('/api/accesos/validar', ['codigo' => 'x'])->assertUnauthorized();
    }

    public function test_acepta_el_numero_de_control_si_se_indica_el_evento(): void
    {
        [, [$a]] = $this->venta('pagado', 1);

        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => strtolower($a->numero_control), 'evento_id' => $this->evento->id])
            ->assertOk()->assertJsonPath('resultado', 'valido');
    }

    // ───────────────────────── Firma HMAC del boleto ─────────────────────────

    public function test_un_boleto_con_firma_alterada_es_rechazado_y_no_se_marca_validado(): void
    {
        [, [$a]] = $this->venta('pagado', 1);
        $a->update(['hash_seguridad' => str_repeat('0', 64)]);

        $this->actingAs($this->org)->postJson('/api/accesos/validar', ['codigo' => $a->token_qr])
            ->assertStatus(409)->assertJsonPath('resultado', 'hash_invalido');

        $this->assertSame('pendiente', $a->fresh()->estatus);
        $this->assertNull($a->fresh()->escaneado_at);
    }

    public function test_un_boleto_movido_a_otra_butaca_o_evento_ya_no_valida(): void
    {
        [, [$a, $b]] = $this->venta('pagado', 2);

        // Registro manipulado: el boleto A apunta a la butaca de B (la firma cubre la butaca real).
        $a->update(['asiento_evento_id' => $b->asiento_evento_id]);
        $this->assertFalse(AccesoSeguridad::esValido($a->fresh()));

        // Registro manipulado: clave de evento distinta a la del evento real de su butaca.
        $b->update(['clave_evento' => (string) ($this->evento->id + 7)]);
        $this->assertFalse(AccesoSeguridad::esValido($b->fresh()));
    }

    // ───────────────────────── Dashboard sobre snapshots ─────────────────────────

    public function test_dashboard_calcula_ingresos_canales_y_recaudo_por_zona_desde_las_lineas_de_venta(): void
    {
        $cajero = User::factory()->create(['rol' => 'vendedor', 'organizador_padre_id' => $this->org->id]);
        [, [$a]] = $this->venta('pagado', 2);              // online
        $this->venta('pagado', 1, $cajero);                // taquilla
        $this->venta('pendiente', 3);                      // no cuenta como ingreso
        $a->update(['estatus' => 'validado', 'escaneado_at' => now()]);

        $res = $this->actingAs($this->org)->getJson("/api/organizador/eventos/{$this->evento->id}/dashboard")->assertOk();

        $res->assertJsonPath('ingresos.brutos', 320)        // 220 + 100 (la taquilla no cobra comisión, R-01)
            ->assertJsonPath('ingresos.comisiones', 20)
            ->assertJsonPath('ingresos.neto', 300)
            ->assertJsonPath('canales.online.boletos', 2)
            ->assertJsonPath('canales.taquilla.boletos', 1)
            ->assertJsonPath('canales.online.ordenes', 1)
            ->assertJsonPath('accesos.validados', 1)
            ->assertJsonPath('accesos.pendientes', 2)
            ->assertJsonPath('por_zona.0.recaudado', 300);
    }

    public function test_la_capacidad_sale_del_plano_y_el_inventario_no_de_las_filas_que_existan(): void
    {
        // 6 butacas: 2 vendidas, 1 reservada vigente, 1 sin zona (no vendible), 2 libres.
        $this->venta('pagado', 2);
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $this->evento->id, [$this->libres[0]]);
        app(EventoComercialService::class)->asignar($this->evento, [['zona_evento_id' => null, 'asiento_ids' => [$this->libres[1]]]]);

        $this->actingAs($this->org)->getJson("/api/organizador/eventos/{$this->evento->id}/dashboard")->assertOk()
            ->assertJsonPath('ocupacion.total', 6)
            ->assertJsonPath('ocupacion.vendidos', 2)
            ->assertJsonPath('ocupacion.reservados', 1)
            ->assertJsonPath('ocupacion.disponibles', 2)
            ->assertJsonPath('ocupacion.no_vendibles', 1)
            ->assertJsonPath('por_zona.0.capacidad', 5);
    }

    public function test_una_reserva_vencida_cuenta_como_disponible_en_el_dashboard(): void
    {
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $this->evento->id, [$this->libres[0]]);
        AsientoEvento::where('evento_id', $this->evento->id)->update(['reservado_hasta' => now()->subMinute()]);

        $this->actingAs($this->org)->getJson("/api/organizador/eventos/{$this->evento->id}/dashboard")
            ->assertJsonPath('ocupacion.reservados', 0)->assertJsonPath('ocupacion.disponibles', 6);
    }

    public function test_el_total_no_se_vuelve_cero_aunque_falte_el_inventario_materializado(): void
    {
        AsientoEvento::where('evento_id', $this->evento->id)->delete(); // p. ej. evento antiguo sin filas de inventario

        $this->actingAs($this->org)->getJson("/api/organizador/eventos/{$this->evento->id}/dashboard")->assertOk()
            ->assertJsonPath('ocupacion.total', 6)->assertJsonPath('ocupacion.no_vendibles', 6);
    }

    public function test_el_reporte_de_ventas_no_cambia_si_despues_se_edita_el_precio_o_el_nombre_de_la_zona(): void
    {
        $this->venta('pagado', 2);
        $url = "/api/organizador/eventos/{$this->evento->id}/dashboard";
        $antes = $this->actingAs($this->org)->getJson($url)->json();

        app(EventoComercialService::class)->actualizarZona($this->zona, ['nombre' => 'VIP Renombrada', 'precio_base' => 5000]);
        $despues = $this->actingAs($this->org)->getJson($url)->json();

        $this->assertSame($antes['ingresos'], $despues['ingresos']);
        $this->assertSame($antes['canales'], $despues['canales']);
        $this->assertEquals(200, $despues['por_zona'][0]['recaudado']);   // 2 boletos × $100 vendidos, no × $5000
        $this->assertSame('VIP Renombrada', $despues['por_zona'][0]['zona']);
        $this->assertSame('General', \App\Models\DetalleVenta::first()->zona_nombre); // el boleto conserva su zona original
    }

    public function test_dashboard_solo_para_el_dueno_o_admin_y_exporta_csv(): void
    {
        $this->venta('pagado', 1);
        $url = "/api/organizador/eventos/{$this->evento->id}/dashboard";

        $this->actingAs(User::factory()->organizador()->create())->getJson($url)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->getJson($url)->assertOk();

        $csv = $this->actingAs($this->org)->get($url . '/export');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('content-type'));
        $this->assertStringContainsString('Evento Compra', $csv->streamedContent());
        $this->assertStringContainsString('General', $csv->streamedContent());
    }

    // ───────────────────────── Estatus rápido ─────────────────────────

    public function test_cambia_el_estatus_del_evento_con_reglas(): void
    {
        $url = "/api/organizador/eventos/{$this->evento->id}/estatus";

        $this->actingAs($this->org)->patchJson($url, ['estatus' => 'finalizado'])->assertOk();
        $this->assertSame('finalizado', $this->evento->fresh()->estatus);

        Evento::whereKey($this->evento->id)->update(['estatus' => 'activo']); // el modelo en memoria quedó desfasado tras el PATCH
        $this->venta();
        $this->actingAs($this->org)->patchJson($url, ['estatus' => 'borrador'])->assertStatus(409); // con ventas no regresa a borrador

        $this->actingAs($this->org)->patchJson($url, ['estatus' => 'inventado'])->assertStatus(422);
        $this->actingAs(User::factory()->organizador()->create())->patchJson($url, ['estatus' => 'activo'])->assertNotFound();
    }
}
