<?php

namespace Tests\Feature;

use App\Models\DatosFiscales;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** RN-30 (dictamen de recintos antes de cotizar), RN-26/RN-27 (ampliación sin redocumentar) y datos fiscales vigentes. */
class DictamenRecintosAmpliacionTest extends TestCase
{
    use CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function dictamen(SolicitudOrganizador $s, int $recintoId, string $decision, ?string $motivo = null)
    {
        return $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/recintos/{$recintoId}/dictamen", ['decision' => $decision, 'motivo' => $motivo]);
    }

    private function cotizar(SolicitudOrganizador $s, array $rentas)
    {
        return $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/cotizar", $this->payloadCotizacion($rentas));
    }

    // ───────── RN-30 ─────────

    public function test_no_se_cotiza_con_recintos_sin_dictaminar(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null, null], 5, 'pendiente_cotizacion');
        $this->verificarRequeridos($s);
        [$a, $b] = $s->recintos->pluck('id')->all();

        $this->cotizar($s, [$a => 1000, $b => 500])->assertStatus(422)->assertJsonPath('message', 'Aprueba o rechaza cada recinto antes de cotizar.');
        $info = $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertOk();
        $this->assertFalse($info->json('puede_cotizar'));
        $this->assertSame(2, $info->json('recintos_sin_dictamen'));
    }

    public function test_el_dictamen_aprueba_o_rechaza_con_motivo_obligatorio(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null, null], 5, 'pendiente_cotizacion');
        [$a, $b] = $s->recintos->pluck('id')->all();

        $this->dictamen($s, $a, 'aprobado')->assertOk()->assertJsonPath('solicitud.recintos.0.estatus_revision', 'aprobado');
        $this->dictamen($s, $b, 'rechazado')->assertStatus(422)->assertJsonValidationErrors('motivo');
        $this->dictamen($s, $b, 'rechazado', 'El plano no coincide con el aforo.')->assertOk()
            ->assertJsonPath('solicitud.recintos.1.estatus_revision', 'rechazado')->assertJsonPath('solicitud.recintos.1.motivo_rechazo', 'El plano no coincide con el aforo.');
        $this->dictamen($s, 999999, 'aprobado')->assertStatus(404);
        $this->dictamen($s, $a, 'quizas')->assertStatus(422);
        // Reversible mientras no se cotice.
        $this->dictamen($s, $b, 'aprobado')->assertOk()->assertJsonPath('solicitud.recintos.1.motivo_rechazo', null);
    }

    public function test_se_cotiza_y_se_cobra_solo_lo_aprobado(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null, null, null], 5, 'pendiente_cotizacion');
        $this->verificarRequeridos($s);
        [$a, $b, $c] = $s->recintos->pluck('id')->all();
        $this->dictamen($s, $a, 'aprobado');
        $this->dictamen($s, $b, 'rechazado', 'No cumple con el aforo mínimo.');
        $this->dictamen($s, $c, 'aprobado');

        // Cotizar el rechazado es un error; cotizar solo los aprobados funciona y el total no lo incluye.
        $this->cotizar($s, [$a => 1000, $b => 500, $c => 2000])->assertStatus(422)->assertJsonValidationErrors('rentas_por_recinto');
        $this->cotizar($s, [$a => 1000, $c => 2000])->assertOk()->assertJsonPath('solicitud.monto_anual_cotizado', 3000);
        $this->assertNull($s->recintos()->findOrFail($b)->renta_anual_cotizada);

        // Tras cotizar, el dictamen queda fijo (el total ya descansa en esos recintos).
        $this->dictamen($s, $b, 'aprobado')->assertStatus(409);
    }

    public function test_sin_ningun_recinto_aprobado_no_se_cotiza(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null], 5, 'pendiente_cotizacion');
        $this->verificarRequeridos($s);
        $id = $s->recintos->first()->id;
        $this->dictamen($s, $id, 'rechazado', 'No procede esta solicitud.');
        $this->cotizar($s, [$id => 1000])->assertStatus(422)->assertJsonPath('message', 'Aprueba al menos un recinto o rechaza la solicitud.');
    }

    public function test_no_se_confirma_el_pago_con_recintos_sin_dictaminar(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [1000], 5);
        $s->update(['pago_confirmado_at' => null]);
        $this->documentoDe($s, 'firma_digital');
        $this->documentoDe($s, 'identificacion_oficial', 'verificado');
        $s->recintos()->update(['estatus_revision' => 'pendiente']);

        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/confirmar-pago")->assertStatus(422)->assertJsonValidationErrors('recintos');
    }

    public function test_solo_el_admin_dictamina(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [null], 5, 'pendiente_cotizacion');
        $this->actingAs($cliente)->putJson("/api/admin/solicitudes-organizador/{$s->id}/recintos/{$s->recintos->first()->id}/dictamen", ['decision' => 'aprobado'])->assertForbidden();
    }

    // ───────── Ampliación sin redocumentar ─────────

    public function test_una_ampliacion_hereda_el_expediente_legal_y_cotiza_sin_documentos(): void
    {
        $org = User::factory()->organizador()->create();
        $s = $this->solicitudEnEsperaPago($org, [null], 5, 'pendiente_cotizacion', 'ampliacion_recintos');
        $this->assertSame([], $s->tiposRequeridos());
        $this->dictamen($s, $s->recintos->first()->id, 'aprobado');

        $info = $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertOk();
        $this->assertTrue($info->json('documentos_heredados'));
        $this->assertSame([], $info->json('documentos_requeridos'));
        $this->assertTrue($info->json('puede_cotizar'));
        $this->cotizar($s, [$s->recintos->first()->id => 5000])->assertOk();
    }

    public function test_una_ampliacion_se_acepta_y_se_cobra_sin_nueva_identificacion(): void
    {
        $org = User::factory()->organizador()->create();
        $s = $this->solicitudEnEsperaPago($org, [5000], 5, 'cotizada', 'ampliacion_recintos');

        $this->actingAs($org)->post("/api/solicitudes-organizador/{$s->id}/aceptar-cotizacion", [
            'acepta_terminos' => '1', 'firma' => UploadedFile::fake()->image('firma.png', 300, 120),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('solicitud.estatus', 'en_espera_pago');
        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/confirmar-pago")->assertOk();
    }

    public function test_un_alta_sigue_exigiendo_sus_documentos(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null], 5, 'pendiente_cotizacion');
        $this->assertCount(3, $s->tiposRequeridos());
        $this->assertFalse($this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->json('documentos_heredados'));
    }

    // ───────── Datos fiscales vigentes (RN-26) ─────────

    private function recintoNuevo(): array
    {
        return ['nombre' => 'Foro Norte', 'ubicacion' => 'CDMX', 'capacidad_declarada' => 100, 'tipo_escenario' => 'frontal', 'filas' => 3, 'columnas' => 4];
    }

    public function test_un_organizador_sin_solicitud_previa_hereda_los_datos_fiscales_de_su_perfil(): void
    {
        $org = User::factory()->organizador()->create(['telefono' => '5512345678']);
        DatosFiscales::create(['usuario_id' => $org->id, 'rfc' => 'ORG010101AB1', 'razon_social' => 'Organizador SA', 'regimen_fiscal' => '601', 'uso_cfdi' => 'G03', 'codigo_postal' => '06600', 'correo_facturacion' => 'f@org.mx']);

        $r = $this->actingAs($org)->getJson('/api/solicitudes-organizador/datos-fiscales-vigentes')->assertOk();
        $this->assertSame('ORG010101AB1', $r->json('data.datos.rfc'));
        $this->assertSame('06600', $r->json('data.datos.codigo_postal_fiscal'));
        $this->assertSame('perfil', $r->json('data.origen.rfc'));

        $this->actingAs($org)->postJson('/api/solicitud-organizador', ['recintos' => [$this->recintoNuevo()]])
            ->assertCreated()->assertJsonPath('solicitud.rfc', 'ORG010101AB1')->assertJsonPath('solicitud.razon_social', 'Organizador SA')->assertJsonPath('solicitud.tipo_solicitud', 'ampliacion_recintos');
    }

    public function test_si_falta_el_telefono_de_contacto_se_pide_en_el_paso_1(): void
    {
        $org = User::factory()->organizador()->create(['telefono' => null]);
        DatosFiscales::create(['usuario_id' => $org->id, 'rfc' => 'ORG010101AB1', 'razon_social' => 'Organizador SA', 'regimen_fiscal' => '601', 'uso_cfdi' => 'G03', 'codigo_postal' => '06600']);

        $this->actingAs($org)->getJson('/api/solicitudes-organizador/datos-fiscales-vigentes')->assertOk()->assertJsonPath('data', null);
        $this->actingAs($org)->postJson('/api/solicitud-organizador', ['recintos' => [$this->recintoNuevo()]])->assertStatus(422)->assertJsonValidationErrors('telefono_contacto');
    }

    public function test_la_solicitud_aprobada_manda_y_el_perfil_completa_campo_a_campo(): void
    {
        $org = User::factory()->organizador()->create();
        DatosFiscales::create(['usuario_id' => $org->id, 'rfc' => 'PER010101AB1', 'razon_social' => 'Del Perfil SA', 'regimen_fiscal' => '612', 'uso_cfdi' => 'G03', 'codigo_postal' => '01000', 'correo_facturacion' => 'perfil@x.mx']);
        SolicitudOrganizador::create(['usuario_id' => $org->id, 'tipo_solicitud' => 'alta_organizador', 'estatus' => 'aprobada', 'rfc' => 'SOL010101AB1', 'razon_social' => 'De la Solicitud SA', 'domicilio_fiscal' => 'Calle 1', 'telefono_contacto' => '5511223344']);

        $r = $this->actingAs($org)->getJson('/api/solicitudes-organizador/datos-fiscales-vigentes')->assertOk();
        $this->assertSame('SOL010101AB1', $r->json('data.datos.rfc'));
        $this->assertSame('Calle 1', $r->json('data.datos.domicilio_fiscal'));
        $this->assertSame('612', $r->json('data.datos.regimen_fiscal'), 'lo que falta en la solicitud sale del perfil');
        $this->assertSame('perfil', $r->json('data.origen.regimen_fiscal'));
        $this->assertStringStartsWith('solicitud #', $r->json('data.origen.rfc'));
    }

    public function test_sin_ningun_dato_fiscal_el_endpoint_responde_null_y_el_422_senala_los_campos(): void
    {
        $org = User::factory()->organizador()->create();
        $this->actingAs($org)->getJson('/api/solicitudes-organizador/datos-fiscales-vigentes')->assertOk()->assertJsonPath('data', null);

        $this->actingAs($org)->postJson('/api/solicitud-organizador', ['recintos' => [$this->recintoNuevo()]])
            ->assertStatus(422)->assertJsonValidationErrors(['razon_social', 'rfc']);
    }

    public function test_el_endpoint_exige_sesion(): void
    {
        $this->getJson('/api/solicitudes-organizador/datos-fiscales-vigentes')->assertUnauthorized();
    }
}
