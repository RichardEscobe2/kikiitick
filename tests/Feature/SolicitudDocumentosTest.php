<?php

namespace Tests\Feature;

use App\Models\SolicitudDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** Expediente documental privado: subida validada, reemplazo, descarga con enlace firmado y verificación del admin. */
class SolicitudDocumentosTest extends TestCase
{
    use CreaSolicitudesSaaS, RefreshDatabase;

    private User $cliente;

    private $solicitud;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->cliente = User::factory()->create();
        $this->solicitud = $this->solicitudEnEsperaPago($this->cliente);
    }

    private function subir(User $u, string $tipo = 'constancia_fiscal', ?UploadedFile $f = null, ?int $id = null)
    {
        return $this->actingAs($u)->postJson('/api/solicitudes-organizador/'.($id ?? $this->solicitud->id).'/documentos', [
            'tipo' => $tipo, 'archivo' => $f ?? UploadedFile::fake()->createWithContent('csf.pdf', str_pad("%PDF-1.4\n", 200 * 1024, ' ')),
        ]);
    }

    public function test_el_solicitante_sube_un_documento_al_disco_privado_sin_exponer_la_ruta(): void
    {
        $r = $this->subir($this->cliente)->assertCreated()
            ->assertJsonPath('documento.tipo', 'constancia_fiscal')->assertJsonPath('documento.nombre_original', 'csf.pdf')
            ->assertJsonPath('documento.subido_por', $this->cliente->id);

        $this->assertArrayNotHasKey('ruta', $r->json('documento'));
        $doc = SolicitudDocumento::firstOrFail();
        $this->assertSame('local', $doc->disco);
        Storage::disk('local')->assertExists($doc->ruta);
        $this->assertStringStartsWith("solicitudes/{$this->solicitud->id}/", $doc->ruta);
    }

    public function test_subir_el_mismo_tipo_reemplaza_el_archivo_y_borra_el_anterior(): void
    {
        $this->subir($this->cliente)->assertCreated();
        $viejo = SolicitudDocumento::firstOrFail();
        $viejo->update(['verificado_at' => now()]);

        $this->subir($this->cliente, 'constancia_fiscal', UploadedFile::fake()->image('nueva.png'))->assertCreated();

        $this->assertSame(1, SolicitudDocumento::count());
        Storage::disk('local')->assertMissing($viejo->ruta);
        $nuevo = SolicitudDocumento::firstOrFail();
        Storage::disk('local')->assertExists($nuevo->ruta);
        $this->assertNull($nuevo->verificado_at, 'un archivo nuevo debe volver a verificarse');
    }

    public function test_validaciones_de_tipo_formato_y_tamano(): void
    {
        $this->subir($this->cliente, 'contrato')->assertStatus(422)->assertJsonValidationErrors('tipo');
        $this->subir($this->cliente, 'otro')->assertStatus(422)->assertJsonValidationErrors('tipo');
        $this->subir($this->cliente, 'constancia_fiscal', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))->assertStatus(422)->assertJsonValidationErrors('archivo');
        $this->subir($this->cliente, 'constancia_fiscal', UploadedFile::fake()->createWithContent('grande.pdf', str_pad("%PDF-1.4\n", 10241 * 1024, ' ')))->assertStatus(422)->assertJsonValidationErrors('archivo');
        $this->subir($this->cliente, 'constancia_fiscal', UploadedFile::fake()->createWithContent('justo.pdf', str_pad("%PDF-1.4\n", 10240 * 1024, ' ')))->assertCreated();
        $this->assertSame(1, SolicitudDocumento::count());
    }

    public function test_un_ajeno_no_ve_ni_sube_y_una_solicitud_cerrada_no_admite_mas_documentos(): void
    {
        $otro = User::factory()->create();
        $this->subir($otro)->assertNotFound();
        $this->actingAs($otro)->getJson("/api/solicitudes-organizador/{$this->solicitud->id}/documentos")->assertNotFound();

        $this->solicitud->update(['estatus' => 'rechazada']);
        $this->subir($this->cliente)->assertForbidden();
    }

    public function test_el_listado_lo_ven_el_solicitante_y_el_admin(): void
    {
        $this->subir($this->cliente)->assertCreated();
        $this->subir($this->cliente, 'identificacion_oficial')->assertCreated();

        foreach ([$this->cliente, User::factory()->admin()->create()] as $u) {
            $r = $this->actingAs($u)->getJson("/api/solicitudes-organizador/{$this->solicitud->id}/documentos")->assertOk()->assertJsonCount(2);
            $this->assertArrayNotHasKey('ruta', $r->json('0'));
        }
    }

    public function test_el_enlace_firmado_descarga_el_archivo_y_caduca(): void
    {
        $this->subir($this->cliente)->assertCreated();
        $doc = SolicitudDocumento::firstOrFail();

        $url = $this->actingAs($this->cliente)->getJson("/api/solicitudes-organizador/{$this->solicitud->id}/documentos/{$doc->id}/enlace")
            ->assertOk()->json('url');
        $this->assertStringContainsString('signature=', $url);

        $descarga = $this->get($url);
        $descarga->assertOk();
        $this->assertStringContainsString('csf.pdf', $descarga->headers->get('Content-Disposition'));

        $this->get($url.'x')->assertForbidden();
        $this->get(preg_replace('/descargar/', 'descargar', $url).'&otro=1')->assertForbidden();

        $this->travel(11)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_el_enlace_solo_lo_emite_quien_puede_ver_la_solicitud(): void
    {
        $this->subir($this->cliente)->assertCreated();
        $doc = SolicitudDocumento::firstOrFail();
        $ruta = "/api/solicitudes-organizador/{$this->solicitud->id}/documentos/{$doc->id}/enlace";

        $this->actingAs(User::factory()->create())->getJson($ruta)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->getJson($ruta)->assertOk();

        $otraSolicitud = $this->solicitudEnEsperaPago($this->cliente);
        $this->actingAs($this->cliente)->getJson("/api/solicitudes-organizador/{$otraSolicitud->id}/documentos/{$doc->id}/enlace")->assertNotFound();
    }

    public function test_el_admin_sube_el_contrato_y_verifica_documentos(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($this->cliente)->postJson("/api/admin/solicitudes-organizador/{$this->solicitud->id}/documentos", [
            'tipo' => 'contrato', 'archivo' => UploadedFile::fake()->createWithContent('c.pdf', str_pad("%PDF-1.4\n", 50 * 1024, ' ')),
        ])->assertForbidden();

        $this->actingAs($admin)->postJson("/api/admin/solicitudes-organizador/{$this->solicitud->id}/documentos", [
            'tipo' => 'contrato', 'archivo' => UploadedFile::fake()->createWithContent('c.pdf', str_pad("%PDF-1.4\n", 50 * 1024, ' ')),
        ])->assertCreated()->assertJsonPath('documento.tipo', 'contrato')->assertJsonPath('documento.subido_por', $admin->id);

        $this->subir($this->cliente)->assertCreated();
        $doc = SolicitudDocumento::where('tipo', 'constancia_fiscal')->firstOrFail();
        $this->actingAs($this->cliente)->putJson("/api/admin/solicitud-documentos/{$doc->id}/verificar")->assertForbidden();
        $this->actingAs($admin)->putJson("/api/admin/solicitud-documentos/{$doc->id}/verificar")->assertOk()
            ->assertJsonPath('documento.verificado_at', fn ($v) => $v !== null);
    }

    public function test_el_resource_de_la_solicitud_incluye_los_documentos(): void
    {
        $this->subir($this->cliente, 'comprobante_pago')->assertCreated();

        $this->actingAs($this->cliente)->getJson("/api/solicitudes-organizador/{$this->solicitud->id}")
            ->assertOk()->assertJsonPath('documentos.0.tipo', 'comprobante_pago');
    }
}
