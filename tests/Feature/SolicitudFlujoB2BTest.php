<?php

namespace Tests\Feature;

use App\Models\SolicitudOrganizador;
use App\Models\Suscripcion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** Cotización por recinto (R-03), vigencia, aviso y confirmación de pago, cierre por quién y SolicitudResource. */
class SolicitudFlujoB2BTest extends TestCase
{
    use CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function cotizar(SolicitudOrganizador $s, array $extra = [], ?array $rentas = null)
    {
        $rentas ??= $s->recintos->mapWithKeys(fn ($r, $i) => [$r->id => 10000 * ($i + 1)])->all();

        $this->verificarRequeridos($s);
        $this->dictaminarTodos($s);

        return $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/cotizar", $this->payloadCotizacion($rentas, array_merge(['comision_porcentaje' => 12], $extra)));
    }

    // ───────── Cotización por recinto ─────────

    public function test_cotizar_guarda_la_renta_por_recinto_y_deriva_el_total_y_la_vigencia_de_15_dias(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null, null], 12, 'pendiente_cotizacion');
        [$a, $b] = $s->recintos->pluck('id')->all();

        $this->cotizar($s, [], [$a => 28000, $b => 20000])->assertOk()
            ->assertJsonPath('solicitud.estatus', 'cotizada')
            ->assertJsonPath('solicitud.monto_anual_cotizado', 48000)
            ->assertJsonPath('solicitud.iva', 7680)
            ->assertJsonPath('solicitud.total_con_iva', 55680)
            ->assertJsonPath('solicitud.recintos.0.renta_anual_cotizada', 28000);

        $s->refresh();
        $this->assertSame('28000.00', $s->recintos->firstWhere('id', $a)->renta_anual_cotizada);
        $this->assertTrue($s->cotizacion_vigente_hasta->isSameDay(now()->addDays(15)));
    }

    public function test_la_vigencia_es_configurable_y_acotada(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [1000], 5, 'pendiente_cotizacion');
        $this->cotizar($s, ['vigencia_dias' => 30])->assertOk();
        $this->assertTrue($s->fresh()->cotizacion_vigente_hasta->isSameDay(now()->addDays(30)));
        $this->cotizar($s, ['vigencia_dias' => 0])->assertStatus(422)->assertJsonValidationErrors('vigencia_dias');
        $this->cotizar($s, ['vigencia_dias' => 91])->assertStatus(422)->assertJsonValidationErrors('vigencia_dias');
    }

    public function test_cotizar_exige_una_renta_positiva_para_cada_recinto_de_la_solicitud(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null, null], 12, 'pendiente_cotizacion');
        [$a, $b] = $s->recintos->pluck('id')->all();

        $this->cotizar($s, [], [$a => 1000])->assertStatus(422)->assertJsonValidationErrors('rentas_por_recinto');
        $this->cotizar($s, [], [$a => 1000, $b => 0])->assertStatus(422);
        $this->cotizar($s, [], [$a => 1000, $b => 500, 999999 => 100])->assertStatus(422)->assertJsonValidationErrors('rentas_por_recinto');
        $this->cotizar($s, [], [])->assertStatus(422);
        $this->assertSame('pendiente_cotizacion', $s->fresh()->estatus, 'una cotización inválida no cambia nada');
    }

    public function test_recotizar_reemplaza_rentas_y_reinicia_la_aceptacion(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [5000], 12, 'cotizada');
        $s->update(['aceptada_cliente_at' => now()]);
        [$a] = $s->recintos->pluck('id')->all();

        $this->cotizar($s, [], [$a => 7000])->assertOk();
        $this->assertNull($s->fresh()->aceptada_cliente_at);
        $this->assertSame(7000.0, (float) $s->fresh()->monto_anual_cotizado);
    }

    // ───────── Aceptar, vigencia ─────────

    public function test_aceptar_una_cotizacion_vencida_devuelve_409(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [1000], 5, 'cotizada');
        $s->update(['cotizacion_vigente_hasta' => now()->subMinute()]);

        $this->aceptarFormal($cliente, $s)
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'venció'));
        $this->assertSame('cotizada', $s->fresh()->estatus);
    }

    public function test_el_resource_marca_la_cotizacion_vencida(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [1000], 5, 'cotizada');
        $s->update(['cotizacion_vigente_hasta' => now()->subDay()]);

        $this->actingAs($cliente)->getJson("/api/solicitudes-organizador/{$s->id}")->assertOk()->assertJsonPath('cotizacion_vencida', true);
    }

    // ───────── Pago: reportar y confirmar ─────────

    public function test_el_solicitante_reporta_su_pago_y_el_admin_lo_confirma(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [1000], 5);
        $s->update(['pago_confirmado_at' => null]);
        $this->documentoDe($s, 'firma_digital');
        $this->documentoDe($s, 'identificacion_oficial', 'verificado');

        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$s->id}/reportar-pago", ['referencia' => 'SPEI 0007-9912'])
            ->assertOk()->assertJsonPath('solicitud.estatus', 'en_espera_pago');
        $this->assertNotNull($s->fresh()->pago_reportado_at);

        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/confirmar-pago")
            ->assertOk()->assertJsonPath('solicitud.pago_confirmado_at', fn ($v) => $v !== null);
        $this->assertSame($this->admin->id, $s->fresh()->pago_confirmado_por);
    }

    public function test_reportar_pago_exige_dueno_y_estado_en_espera_de_pago(): void
    {
        $cliente = User::factory()->create();
        $enCotizacion = $this->solicitudEnEsperaPago($cliente, [1000], 5, 'cotizada');
        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$enCotizacion->id}/reportar-pago")->assertStatus(409);

        $enPago = $this->solicitudEnEsperaPago(User::factory()->create(), [1000], 5);
        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$enPago->id}/reportar-pago")->assertNotFound();
        $this->actingAs($this->admin)->postJson("/api/solicitudes-organizador/{$enPago->id}/reportar-pago")->assertNotFound();
    }

    public function test_confirmar_pago_es_solo_del_admin_y_solo_en_espera_de_pago(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [1000], 5, 'cotizada');

        $this->actingAs($cliente)->putJson("/api/admin/solicitudes-organizador/{$s->id}/confirmar-pago")->assertForbidden();
        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/confirmar-pago")->assertStatus(409);
    }

    public function test_aprobar_sin_pago_confirmado_devuelve_409_y_no_crea_nada(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [1000], 5);
        $s->update(['pago_confirmado_at' => null]);

        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/aprobar", ['recintos_aprobados' => $s->recintos->pluck('id')->all()])
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'pago'));
        $this->assertSame(0, Suscripcion::count());
        $this->assertSame('cliente', $cliente->fresh()->rol);
    }

    // ───────── Cierre: quién cerró ─────────

    public function test_declinar_marca_cerrada_por_solicitante_y_rechazar_cerrada_por_admin(): void
    {
        $cliente = User::factory()->create();
        $a = $this->solicitudEnEsperaPago($cliente, [1000], 5, 'cotizada');
        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$a->id}/declinar-cotizacion")->assertOk()
            ->assertJsonPath('solicitud.cerrada_por', 'solicitante')->assertJsonPath('solicitud.estatus', 'rechazada');

        $otro = User::factory()->create();
        $b = $this->solicitudEnEsperaPago($otro, [1000], 5, 'pendiente_cotizacion');
        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$b->id}/rechazar", ['motivo' => 'Documentos ilegibles'])->assertOk()
            ->assertJsonPath('solicitud.cerrada_por', 'admin')->assertJsonPath('solicitud.motivo_rechazo', 'Documentos ilegibles');
    }

    // ───────── SolicitudResource ─────────

    public function test_admin_show_trae_sla_cotizacion_recintos_y_documentos(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [28000, 20000], 12, 'pendiente_cotizacion');
        \DB::table('solicitudes_organizador')->where('id', $s->id)->update(['created_at' => now()->subHours(20)]);

        $r = $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertOk();

        $r->assertJsonPath('estatus', 'pendiente_cotizacion')
            ->assertJsonPath('sla.horas_limite', 24)
            ->assertJsonPath('sla.vencido', false)
            ->assertJsonPath('solicitante.nombre', $s->usuario->nombre)
            ->assertJsonCount(2, 'recintos')
            ->assertJsonStructure(['documentos', 'cerrada_por', 'pago_reportado_at', 'cotizacion_vigente_hasta', 'recintos' => [['id', 'nombre', 'capacidad_declarada', 'estatus_revision', 'renta_anual_cotizada']]]);
        $this->assertEqualsWithDelta(4, $r->json('sla.horas_restantes'), 1);
        $this->assertArrayNotHasKey('layout_json', $r->json('recintos.0'), 'el plano no viaja en listados ni en la vista del admin sin pedirlo');
    }

    public function test_sla_vencido_y_sin_sla_una_vez_cotizada(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [1000], 5, 'pendiente_cotizacion');
        \DB::table('solicitudes_organizador')->where('id', $s->id)->update(['created_at' => now()->subHours(30)]);
        $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertJsonPath('sla.vencido', true)->assertJsonPath('sla.horas_restantes', 0);

        $s->update(['estatus' => 'cotizada']);
        $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertJsonPath('sla', null);
    }

    public function test_el_solicitante_ve_sus_solicitudes_sin_datos_ajenos_ni_planos_en_el_listado(): void
    {
        $cliente = User::factory()->create();
        $mia = $this->solicitudEnEsperaPago($cliente, [1000], 5);
        $this->solicitudEnEsperaPago(User::factory()->create(), [1000], 5);

        $r = $this->actingAs($cliente)->getJson('/api/solicitudes-organizador')->assertOk();
        $r->assertJsonCount(1)->assertJsonPath('0.id', $mia->id);
        $this->assertArrayNotHasKey('layout_json', $r->json('0.recintos.0'));
        $this->actingAs($cliente)->getJson("/api/solicitudes-organizador/{$mia->id}")->assertOk()->assertJsonStructure(['recintos' => [['layout_json']]]);
    }

    public function test_el_admin_filtra_la_bandeja_por_estatus(): void
    {
        $this->solicitudEnEsperaPago(User::factory()->create(), [1], 1, 'pendiente_cotizacion');
        $this->solicitudEnEsperaPago(User::factory()->create(), [1], 1, 'cotizada');

        $this->actingAs($this->admin)->getJson('/api/admin/solicitudes-organizador?estatus=cotizada')->assertOk()->assertJsonCount(1)->assertJsonPath('0.estatus', 'cotizada');
    }
}
