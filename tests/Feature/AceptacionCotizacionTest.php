<?php

namespace Tests\Feature;

use App\Models\SolicitudComentario;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use App\Notifications\AclaracionRecibidaNotification;
use App\Notifications\CotizacionAceptadaNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** A-04 · RN-28 / RF-26: aceptación formal de la cotización (términos + firma + identificación) y aclaraciones. */
class AceptacionCotizacionTest extends TestCase
{
    use CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private User $admin;

    private User $cliente;

    private SolicitudOrganizador $s;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->cliente = User::factory()->create();
        $this->s = $this->solicitudEnEsperaPago($this->cliente, [28000, 20000], 6, 'cotizada');
        $this->s->update(['comision_porcentaje' => 8, 'meses_contrato' => 18]);
    }

    public function test_aceptar_guarda_firma_identificacion_y_la_evidencia(): void
    {
        Notification::fake();

        $r = $this->aceptarFormal($this->cliente, $this->s)->assertOk()->assertJsonPath('solicitud.estatus', 'en_espera_pago');

        $s = $this->s->fresh();
        $this->assertSame([config('kikitick.terminos_version'), true], [$s->terminos_version, $s->terminos_aceptados_at !== null]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $s->aceptacion_huella);
        $this->assertNotNull($s->aceptacion_ip);
        $this->assertSame(['firma_digital', 'identificacion_oficial'], SolicitudDocumento::where('solicitud_id', $s->id)->orderBy('tipo')->pluck('tipo')->sortBy(fn ($t) => $t === 'firma_digital' ? 0 : 1)->values()->all());
        $firma = SolicitudDocumento::where('solicitud_id', $s->id)->where('tipo', 'firma_digital')->firstOrFail();
        Storage::disk('local')->assertExists($firma->ruta);
        $this->assertNull($r->json('solicitud.aceptacion.ip'), 'la IP no se expone al solicitante');
        $this->assertSame(16, strlen($r->json('solicitud.aceptacion.huella')));
    }

    public function test_el_admin_si_ve_la_ip_y_se_le_avisa(): void
    {
        Notification::fake();
        $this->aceptarFormal($this->cliente, $this->s)->assertOk();

        Notification::assertSentTo($this->admin, CotizacionAceptadaNotification::class, fn ($n) => str_contains($n->mensaje(), 'aceptó la cotización #'.$this->s->id));
        $this->actingAs($this->admin)->getJson("/api/admin/solicitudes-organizador/{$this->s->id}")->assertJsonPath('aceptacion.ip', fn ($ip) => $ip !== null);
    }

    public function test_sin_terminos_o_sin_firma_es_422_y_no_cambia_nada(): void
    {
        $this->aceptarFormal($this->cliente, $this->s, ['acepta_terminos' => '0'])->assertStatus(422)->assertJsonValidationErrors('acepta_terminos');
        $this->actingAs($this->cliente)->post("/api/solicitudes-organizador/{$this->s->id}/aceptar-cotizacion", ['acepta_terminos' => '1', 'identificacion' => UploadedFile::fake()->createWithContent('ine.pdf', str_pad("%PDF-1.4\n", 50 * 1024, ' '))], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('firma');

        $this->assertSame('cotizada', $this->s->fresh()->estatus);
        $this->assertSame(0, SolicitudDocumento::where('solicitud_id', $this->s->id)->count());
    }

    public function test_una_firma_que_no_es_un_png_de_verdad_se_rechaza(): void
    {
        $falsa = UploadedFile::fake()->createWithContent('firma.png', '<?php echo "no soy una imagen"; ?>');

        $this->aceptarFormal($this->cliente, $this->s, ['firma' => $falsa])->assertStatus(422)->assertJsonValidationErrors('firma');
        $this->aceptarFormal($this->cliente, $this->s, ['firma' => UploadedFile::fake()->image('firma.jpg', 300, 100)])->assertStatus(422)->assertJsonValidationErrors('firma');
        $this->assertSame('cotizada', $this->s->fresh()->estatus);
    }

    public function test_sin_identificacion_verificada_se_exige_adjuntarla(): void
    {
        $this->actingAs($this->cliente)->post("/api/solicitudes-organizador/{$this->s->id}/aceptar-cotizacion", [
            'acepta_terminos' => '1', 'firma' => UploadedFile::fake()->image('firma.png', 300, 100),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('identificacion');

        $this->assertSame('cotizada', $this->s->fresh()->estatus);
        $this->assertSame(0, SolicitudDocumento::where('solicitud_id', $this->s->id)->count(), 'es atómico: ni la firma queda guardada');
    }

    public function test_con_la_identificacion_ya_verificada_no_se_pide_otra(): void
    {
        $this->documentoDe($this->s, 'identificacion_oficial', 'verificado');

        $this->actingAs($this->cliente)->post("/api/solicitudes-organizador/{$this->s->id}/aceptar-cotizacion", [
            'acepta_terminos' => '1', 'firma' => UploadedFile::fake()->image('firma.png', 300, 100),
        ], ['Accept' => 'application/json'])->assertOk();
    }

    public function test_volver_a_cotizar_anula_la_aceptacion_anterior(): void
    {
        $this->aceptarFormal($this->cliente, $this->s)->assertOk();
        $this->verificarRequeridos($this->s->fresh());
        $this->dictaminarTodos($this->s);
        SolicitudOrganizador::whereKey($this->s->id)->update(['estatus' => 'cotizada']);

        $rentas = $this->s->recintos->mapWithKeys(fn ($r) => [$r->id => 12000])->all();
        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$this->s->id}/cotizar", $this->payloadCotizacion($rentas))->assertOk();

        $s = $this->s->fresh();
        $this->assertNull($s->terminos_aceptados_at);
        $this->assertNull($s->aceptacion_huella);
        $this->assertNull($s->aceptada_cliente_at);
    }

    public function test_el_pago_no_se_confirma_sin_firma_ni_identificacion_verificada(): void
    {
        $this->aceptarFormal($this->cliente, $this->s)->assertOk();   // INE queda pendiente

        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$this->s->id}/confirmar-pago")
            ->assertStatus(422)->assertJsonPath('message', 'Falta la firma o la identificación verificada del solicitante.');

        $this->verificarIdentificacion($this->s);
        $this->actingAs($this->admin)->putJson("/api/admin/solicitudes-organizador/{$this->s->id}/confirmar-pago")->assertOk();
    }

    public function test_una_solicitud_ajena_se_comporta_como_inexistente(): void
    {
        $this->aceptarFormal(User::factory()->create(), $this->s)->assertNotFound();
    }

    // ───────── Aclaraciones ─────────

    public function test_el_solicitante_escribe_y_se_avisa_a_los_admins_y_viceversa(): void
    {
        Notification::fake();

        $this->actingAs($this->cliente)->postJson("/api/solicitudes-organizador/{$this->s->id}/comentarios", ['cuerpo' => '¿El IVA está incluido en la renta anual?'])->assertCreated();
        Notification::assertSentTo($this->admin, AclaracionRecibidaNotification::class, fn ($n) => $n->ruta() === '/admin/solicitudes/'.$this->s->id && str_contains($n->mensaje(), 'IVA'));

        $this->actingAs($this->admin)->postJson("/api/admin/solicitudes-organizador/{$this->s->id}/comentarios", ['cuerpo' => 'No: el IVA se suma al total.'])->assertCreated();
        Notification::assertSentTo($this->cliente, AclaracionRecibidaNotification::class, fn ($n) => $n->ruta() === '/mis-solicitudes/'.$this->s->id);

        $hilo = $this->actingAs($this->cliente)->getJson("/api/solicitudes-organizador/{$this->s->id}/comentarios")->assertOk()->json('data');
        $this->assertSame(['solicitante', 'admin'], array_column($hilo, 'rol_autor'));
        $this->assertSame('KikiiTick', $hilo[1]['autor']);
    }

    public function test_el_hilo_solo_lo_ven_las_partes_y_solo_mientras_la_solicitud_esta_abierta(): void
    {
        $this->actingAs(User::factory()->create())->getJson("/api/solicitudes-organizador/{$this->s->id}/comentarios")->assertNotFound();
        $this->actingAs($this->cliente)->getJson("/api/admin/solicitudes-organizador/{$this->s->id}/comentarios")->assertForbidden();

        $this->s->update(['estatus' => 'rechazada']);
        $this->actingAs($this->cliente)->postJson("/api/solicitudes-organizador/{$this->s->id}/comentarios", ['cuerpo' => 'Una duda tardía sobre el cierre.'])->assertStatus(409);
        $this->assertSame(0, SolicitudComentario::count());
    }

    public function test_el_mensaje_es_obligatorio_y_tiene_tope(): void
    {
        $this->actingAs($this->cliente)->postJson("/api/solicitudes-organizador/{$this->s->id}/comentarios", [])->assertStatus(422);
        $this->actingAs($this->cliente)->postJson("/api/solicitudes-organizador/{$this->s->id}/comentarios", ['cuerpo' => str_repeat('a', 1001)])->assertStatus(422);
    }
}
