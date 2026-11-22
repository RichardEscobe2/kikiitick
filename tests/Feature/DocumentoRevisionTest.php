<?php

namespace Tests\Feature;

use App\Models\SolicitudDocumento;
use App\Models\User;
use App\Notifications\DocumentoRechazadoNotification;
use App\Notifications\DocumentoResubidoNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** A-01 · RF-24: revisión individual de documentos (verificar o rechazar con motivo) y resubida. */
class DocumentoRevisionTest extends TestCase
{
    use CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private User $admin;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->cliente = User::factory()->create();
    }

    private function solicitudConDocumento(string $estatus = 'pendiente_cotizacion'): array
    {
        $s = $this->solicitudEnEsperaPago($this->cliente, [1000], 5, $estatus);

        return [$s, $this->documentoDe($s, 'constancia_fiscal')];
    }

    public function test_rechazar_sin_motivo_o_con_motivo_corto_es_422(): void
    {
        [, $doc] = $this->solicitudConDocumento();

        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/rechazar")->assertStatus(422)->assertJsonValidationErrors('motivo');
        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/rechazar", ['motivo' => 'corto'])->assertStatus(422);
        $this->assertSame('pendiente', $doc->fresh()->estatus);
    }

    public function test_rechazar_guarda_el_motivo_y_avisa_al_solicitante_por_correo_y_campana(): void
    {
        Notification::fake();
        [, $doc] = $this->solicitudConDocumento();

        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/rechazar", ['motivo' => 'La constancia está cortada y no se lee el RFC.'])
            ->assertOk()->assertJsonPath('documento.estatus', 'rechazado')->assertJsonPath('documento.motivo_rechazo', 'La constancia está cortada y no se lee el RFC.');

        $doc->refresh();
        $this->assertSame([$this->admin->id, null], [$doc->revisado_por, $doc->verificado_at]);
        Notification::assertSentTo($this->cliente, DocumentoRechazadoNotification::class, function ($n, $canales) {
            $this->assertEqualsCanonicalizing(['mail', 'database'], $canales);

            return str_contains($n->mensaje(), 'La constancia está cortada') && str_contains($n->mensaje(), 'constancia de situación fiscal');
        });
    }

    public function test_solo_el_admin_rechaza_y_el_contrato_no_se_rechaza(): void
    {
        [$s, $doc] = $this->solicitudConDocumento();
        $contrato = $this->documentoDe($s, 'contrato');

        $this->actingAs($this->cliente)->putJson("/api/admin/solicitud-documentos/{$doc->id}/rechazar", ['motivo' => 'Quiero rechazar mi propio documento.'])->assertForbidden();
        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$contrato->id}/rechazar", ['motivo' => 'El contrato no se rechaza así.'])->assertStatus(422);
    }

    public function test_una_solicitud_cerrada_no_admite_revision_409(): void
    {
        [, $doc] = $this->solicitudConDocumento('rechazada');

        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/rechazar", ['motivo' => 'Ya no tiene sentido revisarlo.'])->assertStatus(409);
    }

    public function test_verificar_deja_el_estatus_y_limpia_un_rechazo_previo(): void
    {
        Notification::fake();
        [, $doc] = $this->solicitudConDocumento();
        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/rechazar", ['motivo' => 'Ilegible, vuelve a escanearlo.'])->assertOk();

        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/verificar")->assertOk()->assertJsonPath('documento.estatus', 'verificado');

        $doc->refresh();
        $this->assertNull($doc->motivo_rechazo);
        $this->assertNotNull($doc->verificado_at);
    }

    public function test_el_solicitante_resube_un_documento_rechazado_y_nace_pendiente_avisando_a_los_admins(): void
    {
        Notification::fake();
        [$s, $doc] = $this->solicitudConDocumento();
        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/rechazar", ['motivo' => 'Ilegible, vuelve a escanearlo.'])->assertOk();

        $this->actingAs($this->cliente)->post("/api/solicitudes-organizador/{$s->id}/documentos", [
            'tipo' => 'constancia_fiscal', 'archivo' => UploadedFile::fake()->createWithContent('nueva.pdf', str_pad("%PDF-1.4\n", 100 * 1024, ' ')),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('documento.estatus', 'pendiente');

        $this->assertSame(1, SolicitudDocumento::where('solicitud_id', $s->id)->where('tipo', 'constancia_fiscal')->count());
        Notification::assertSentTo($this->admin, DocumentoResubidoNotification::class, fn ($n, $canales) => $canales === ['database']);
    }

    public function test_un_documento_verificado_no_se_reemplaza_422(): void
    {
        [$s, $doc] = $this->solicitudConDocumento();
        $this->actingAs($this->admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/verificar")->assertOk();

        $this->actingAs($this->cliente)->post("/api/solicitudes-organizador/{$s->id}/documentos", [
            'tipo' => 'constancia_fiscal', 'archivo' => UploadedFile::fake()->createWithContent('otra.pdf', str_pad("%PDF-1.4\n", 100 * 1024, ' ')),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ya fue verificado'));
    }
}
