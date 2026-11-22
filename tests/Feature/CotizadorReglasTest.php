<?php

namespace Tests\Feature;

use App\Models\SolicitudOrganizador;
use App\Models\User;
use App\Notifications\CotizacionListaNotification;
use App\Notifications\SolicitudRechazadaNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** A-03 / A-02 · RN-21, RN-22, RN-27 y avisos: reglas del cotizador y rechazo de la solicitud. */
class CotizadorReglasTest extends TestCase
{
    use CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private User $admin;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->cliente = User::factory()->create();
    }

    private function pendiente(?string $rfc = null): SolicitudOrganizador
    {
        $s = $this->solicitudEnEsperaPago($this->cliente, [10000, 5000], 5, 'pendiente_cotizacion');
        if ($rfc) {
            $s->update(['rfc' => $rfc]);
        }

        return $s->fresh('recintos');
    }

    private function cotizar(SolicitudOrganizador $s, array $extra = [])
    {
        $rentas = $s->recintos->mapWithKeys(fn ($r) => [$r->id => 10000])->all();

        $this->dictaminarTodos($s);

        return $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/cotizar", $this->payloadCotizacion($rentas, $extra));
    }

    // ───────── RN-27: documentos verificados ─────────

    public function test_sin_documentos_verificados_no_se_cotiza_y_el_resource_lo_explica(): void
    {
        $s = $this->pendiente('LLN210315AB7');   // 12 caracteres: persona moral

        $r = $this->cotizar($s)->assertStatus(422)->assertJsonPath('errors.documentos', ['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva']);
        $this->assertSame('pendiente_cotizacion', $s->fresh()->estatus);

        $info = $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertOk();
        $this->assertFalse($info->json('puede_cotizar'));
        $this->assertCount(3, $info->json('documentos_requeridos'));
        $this->assertSame('faltante', $info->json('documentos_requeridos.0.estatus'));
    }

    public function test_una_persona_fisica_no_necesita_acta_constitutiva(): void
    {
        $s = $this->pendiente('PEPJ800101ABC');   // 13 caracteres
        $this->documentoDe($s, 'constancia_fiscal', 'verificado');
        $this->documentoDe($s, 'identificacion_oficial', 'verificado');
        $this->dictaminarTodos($s);

        $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertJsonPath('puede_cotizar', true)->assertJsonCount(2, 'documentos_requeridos');
        $this->cotizar($s)->assertOk()->assertJsonPath('solicitud.estatus', 'cotizada');
    }

    public function test_un_documento_pendiente_o_rechazado_tampoco_basta(): void
    {
        $s = $this->pendiente('LLN210315AB7');
        $this->documentoDe($s, 'constancia_fiscal', 'verificado');
        $this->documentoDe($s, 'identificacion_oficial', 'pendiente');
        $this->documentoDe($s, 'acta_constitutiva', 'rechazado');

        $this->cotizar($s)->assertStatus(422)->assertJsonPath('errors.documentos', ['identificacion_oficial', 'acta_constitutiva']);
    }

    // ───────── RN-21: comisión en porcentaje ─────────

    public function test_la_comision_acepta_hasta_12_y_rechaza_mas(): void
    {
        $s = $this->pendiente();
        $this->verificarRequeridos($s);

        $this->cotizar($s, ['comision_porcentaje' => 12.01])->assertStatus(422)->assertJsonValidationErrors('comision_porcentaje')
            ->assertJsonPath('errors.comision_porcentaje.0', fn ($m) => str_contains($m, '12'));
        $this->cotizar($s, ['comision_porcentaje' => -1])->assertStatus(422);
        $this->cotizar($s, ['comision_porcentaje' => 12])->assertOk()->assertJsonPath('solicitud.comision_porcentaje', 12);
        $this->assertEquals(12, $s->fresh()->comision_porcentaje);
    }

    // ───────── RN-22: contrato en meses ─────────

    public function test_el_contrato_dura_de_1_a_30_meses(): void
    {
        $s = $this->pendiente();
        $this->verificarRequeridos($s);

        foreach ([0, 31, 36] as $mal) {
            $this->cotizar($s, ['meses_contrato' => $mal])->assertStatus(422)->assertJsonValidationErrors('meses_contrato');
        }
        $this->cotizar($s, ['meses_contrato' => 30])->assertOk()->assertJsonPath('solicitud.meses_contrato', 30);
    }

    public function test_la_vigencia_de_la_cotizacion_en_dias_es_un_concepto_distinto(): void
    {
        $s = $this->pendiente();
        $this->verificarRequeridos($s);

        $this->cotizar($s, ['meses_contrato' => 18, 'vigencia_dias' => 20])->assertOk();

        $s->refresh();
        $this->assertSame(18, (int) $s->meses_contrato);
        $this->assertTrue($s->cotizacion_vigente_hasta->isSameDay(now()->addDays(20)));
    }

    // ───────── Datos bancarios ─────────

    public function test_la_clabe_se_valida_y_la_referencia_sale_del_folio(): void
    {
        $s = $this->pendiente();
        $this->verificarRequeridos($s);
        $banco = ['banco' => 'BBVA México', 'beneficiario' => 'KikiiTick SA de CV'];

        $this->cotizar($s, ['datos_bancarios' => $banco + ['clabe' => '012180001234567890']])->assertStatus(422)->assertJsonValidationErrors('datos_bancarios.clabe');
        $this->cotizar($s, ['datos_bancarios' => $banco + ['clabe' => '1234']])->assertStatus(422);
        $this->cotizar($s, ['datos_bancarios' => ['banco' => 'BBVA']])->assertStatus(422);

        $ok = $this->cotizar($s, ['datos_bancarios' => $banco + ['clabe' => '0121 8000 1234 5678 99']])->assertOk();
        $this->assertSame('012180001234567899', $ok->json('solicitud.datos_bancarios.clabe'));
        $this->assertSame('KT-'.str_pad((string) $s->id, 6, '0', STR_PAD_LEFT), $ok->json('solicitud.referencia_pago'));
    }

    // ───────── Aviso «cotización lista» ─────────

    public function test_al_cotizar_se_avisa_al_solicitante_por_correo_y_campana(): void
    {
        Notification::fake();
        $s = $this->pendiente();
        $this->verificarRequeridos($s);

        $this->cotizar($s)->assertOk();

        Notification::assertSentTo($this->cliente, CotizacionListaNotification::class, fn ($n, $canales) => $canales === ['mail', 'database'] && str_contains($n->mensaje(), 'cotización lista'));
    }

    public function test_un_cotizar_que_falla_no_avisa(): void
    {
        Notification::fake();
        $s = $this->pendiente();

        $this->cotizar($s)->assertStatus(422);

        Notification::assertNothingSent();
    }

    // ───────── A-02: rechazo de la solicitud ─────────

    public function test_rechazar_sin_motivo_es_422_y_con_motivo_avisa_con_el_texto_exacto(): void
    {
        Notification::fake();
        $s = $this->pendiente();

        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/rechazar")->assertStatus(422)->assertJsonValidationErrors('motivo');
        $this->assertSame('pendiente_cotizacion', $s->fresh()->estatus);

        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/rechazar", ['motivo' => 'El aforo declarado no coincide con el plano.'])->assertOk();

        Notification::assertSentTo($this->cliente, SolicitudRechazadaNotification::class, fn ($n) => $n->mensaje() === 'Motivo: El aforo declarado no coincide con el plano.' && $n->ruta() === '/solicitud/nueva');
    }

    public function test_el_cliente_que_declina_no_se_notifica_a_si_mismo_y_puede_volver_a_aplicar(): void
    {
        Notification::fake();
        $s = $this->solicitudEnEsperaPago($this->cliente, [1000], 5, 'cotizada');

        $this->actingAs($this->cliente)->postJson("/api/solicitudes-organizador/{$s->id}/declinar-cotizacion", ['motivo' => 'Es muy cara.'])->assertOk();

        Notification::assertNothingSent();
        $this->actingAs($this->cliente->fresh())->getJson('/api/solicitudes-organizador/vigente')->assertJsonPath('data', null);
    }
}
