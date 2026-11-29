<?php

namespace Tests\Feature;

use App\Models\CambioExpediente;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use App\Notifications\CambioExpedienteNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** El organizador consulta su expediente y pide cambios: quedan «En revisión» y lo vigente no se toca hasta aprobar. */
class CambiosExpedienteTest extends TestCase
{
    use CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private User $org;

    private User $admin;

    private SolicitudOrganizador $s;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->org = User::factory()->create(['rol' => 'organizador', 'estatus_organizador' => 'aprobado']);
        $this->s = $this->solicitudEnEsperaPago($this->org, [1000], 6, 'aprobada');
        $doc = $this->documentoDe($this->s, 'constancia_fiscal', 'verificado');
        Storage::disk('local')->put($doc->ruta, 'viejo');
    }

    private function subir()
    {
        return $this->actingAs($this->org)->post('/api/perfil/expediente/documento', ['tipo' => 'constancia_fiscal', 'archivo' => UploadedFile::fake()->createWithContent('nueva.pdf', "%PDF-1.4\nnuevo")], ['Accept' => 'application/json']);
    }

    public function test_el_documento_nuevo_queda_en_revision_y_se_aplica_al_aprobar(): void
    {
        $this->actingAs($this->org)->getJson('/api/perfil/expediente')->assertOk()->assertJsonPath('data.documentos.0.reemplazable', true);
        $this->subir()->assertCreated()->assertJsonPath('cambio.estatus', 'en_revision');
        $this->subir()->assertStatus(409);
        $this->assertSame('constancia_fiscal.pdf', SolicitudDocumento::first()->nombre_original, 'lo vigente no cambia');
        $this->assertSame('aprobado', $this->org->fresh()->estatus_organizador, 'sigue operando');
        Notification::assertSentTo($this->admin, CambioExpedienteNotification::class);

        $c = CambioExpediente::firstOrFail();
        $viejo = SolicitudDocumento::first()->ruta;
        $this->actingAs($this->org)->putJson("/api/admin/cambios-expediente/{$c->id}", ['decision' => 'aprobado'])->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/admin/cambios-expediente')->assertJsonCount(1);
        $this->actingAs($this->admin)->putJson("/api/admin/cambios-expediente/{$c->id}", ['decision' => 'aprobado'])->assertOk();

        $doc = SolicitudDocumento::firstOrFail();
        $this->assertSame(['nueva.pdf', 'verificado'], [$doc->nombre_original, $doc->estatus]);
        Storage::disk('local')->assertMissing($viejo);
        Storage::disk('local')->assertExists($doc->ruta);
    }

    public function test_rechazar_exige_motivo_y_conserva_los_datos(): void
    {
        $this->actingAs($this->org)->postJson('/api/perfil/expediente/fiscales', ['razon_social' => 'Nueva Razón SA', 'rfc' => $this->s->rfc])->assertCreated();
        $c = CambioExpediente::firstOrFail();
        $this->assertSame(['razon_social' => 'Nueva Razón SA'], $c->datos);

        $this->actingAs($this->admin)->putJson("/api/admin/cambios-expediente/{$c->id}", ['decision' => 'rechazado'])->assertStatus(422);
        $this->actingAs($this->admin)->putJson("/api/admin/cambios-expediente/{$c->id}", ['decision' => 'rechazado', 'motivo' => 'No coincide con la constancia.'])->assertOk();
        $this->assertSame('Lucha Libre Neza S.A. de C.V.', $this->s->fresh()->razon_social);
    }

    public function test_con_codigo_obligatorio_no_se_acepta_sin_el(): void
    {
        config(['kikitick.otp' => 'obligatorio']);

        $this->subir()->assertStatus(422)->assertJsonValidationErrors('codigo');
        $this->assertSame(0, CambioExpediente::count());
    }

    public function test_un_cliente_no_tiene_expediente(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/perfil/expediente')->assertOk()->assertJsonPath('data', null);
        $this->actingAs(User::factory()->create())->postJson('/api/perfil/expediente/fiscales', ['razon_social' => 'X', 'rfc' => 'XAXX010101000'])->assertNotFound();
    }
}
