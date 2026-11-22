<?php

namespace Tests\Feature\Security;

use App\Models\SolicitudDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** OWASP A01/A02: INE, acta, constancia, firma y comprobantes viven en disco PRIVADO y solo se sirven con propiedad/rol y enlace firmado. */
class DocumentosPrivadosTest extends TestCase
{
    use CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private User $dueno;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->dueno = User::factory()->create();
    }

    private function subir(string $tipo = 'identificacion_oficial'): array
    {
        $s = $this->solicitudEnEsperaPago($this->dueno, [1000], 5, 'pendiente_cotizacion');
        $r = $this->actingAs($this->dueno)->post("/api/solicitudes-organizador/{$s->id}/documentos", ['tipo' => $tipo, 'archivo' => UploadedFile::fake()->createWithContent('ine.pdf', str_pad("%PDF-1.4\n", 50 * 1024, ' '))], ['Accept' => 'application/json'])->assertCreated();

        return [$s, $r->json('documento.id') ?? $r->json('id') ?? SolicitudDocumento::value('id')];
    }

    public function test_los_archivos_se_guardan_en_el_disco_privado_y_nunca_en_el_publico(): void
    {
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.local.root'), 'el disco por defecto es privado');
        $this->assertStringNotContainsString('public', (string) config('filesystems.disks.local.root'));
        [$s] = $this->subir();
        $doc = SolicitudDocumento::firstOrFail();

        $this->assertSame('local', $doc->disco);
        Storage::disk('local')->assertExists($doc->ruta);
        $this->assertFalse(Storage::disk('public')->exists($doc->ruta), 'nada del expediente en storage/app/public');
        $this->assertStringStartsWith("solicitudes/{$s->id}/", $doc->ruta);
    }

    public function test_el_endpoint_de_listado_no_expone_rutas_internas(): void
    {
        [$s] = $this->subir();
        $r = $this->actingAs($this->dueno)->getJson("/api/solicitudes-organizador/{$s->id}/documentos")->assertOk();
        $this->assertStringNotContainsString('solicitudes/', json_encode($r->json()), 'la ruta interna no sale en la respuesta');
        $this->assertStringNotContainsString('ruta', json_encode($r->json()));
    }

    public function test_sin_firma_o_con_firma_alterada_la_descarga_es_403_y_sin_sesion_el_enlace_es_401(): void
    {
        [$s, $docId] = $this->subir();

        $this->get("/api/documentos-solicitud/{$docId}/descargar")->assertForbidden();                       // sin firma
        $firmada = $this->actingAs($this->dueno)->getJson("/api/solicitudes-organizador/{$s->id}/documentos/{$docId}/enlace")->assertOk()->json('url');
        $this->get($firmada.'x')->assertForbidden();                                                         // firma alterada
        $this->get(str_replace("/{$docId}/", '/'.($docId + 1).'/', $firmada))->assertForbidden();            // otro documento con la firma de este
        $this->get($firmada)->assertOk();                                                                    // enlace legítimo

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/solicitudes-organizador/{$s->id}/documentos/{$docId}/enlace")->assertUnauthorized();
    }

    public function test_el_enlace_firmado_caduca(): void
    {
        [, $docId] = $this->subir();
        $vencido = URL::temporarySignedRoute('solicitud-documentos.descargar', now()->subMinute(), ['documento' => $docId]);
        $this->get($vencido)->assertForbidden();
    }

    public function test_solo_el_dueno_y_el_admin_obtienen_enlace_otros_roles_reciben_404_o_403(): void
    {
        [$s, $docId] = $this->subir();
        $url = "/api/solicitudes-organizador/{$s->id}/documentos/{$docId}/enlace";

        foreach ([User::factory()->create(), User::factory()->organizador()->create(), User::factory()->vendedor()->create(), User::factory()->acceso()->create()] as $intruso) {
            $this->assertContains($this->actingAs($intruso)->getJson($url)->status(), [403, 404]);
        }
        $this->actingAs(User::factory()->admin()->create())->getJson($url)->assertOk();
        $this->actingAs($this->dueno)->getJson($url)->assertOk();
    }

    public function test_el_disco_publico_no_sirve_el_expediente_por_url_directa(): void
    {
        [$s] = $this->subir('constancia_fiscal');
        $doc = SolicitudDocumento::firstOrFail();
        // Las URLs /storage/* solo mapean storage/app/public: el expediente no está ahí y el servidor devuelve el shell de la SPA, no el archivo.
        foreach (['/storage/'.$doc->ruta, "/storage/solicitudes/{$s->id}"] as $url) {
            $r = $this->get($url);
            $this->assertStringContainsString('id="app"', $r->getContent());
            $this->assertStringNotContainsString('%PDF', $r->getContent());
        }
        $this->assertFileDoesNotExist(public_path('storage/'.$doc->ruta));
    }

    public function test_un_archivo_ejecutable_disfrazado_no_se_acepta(): void
    {
        $s = $this->solicitudEnEsperaPago($this->dueno, [1000], 5, 'pendiente_cotizacion');
        $this->actingAs($this->dueno)->post("/api/solicitudes-organizador/{$s->id}/documentos", ['tipo' => 'identificacion_oficial', 'archivo' => UploadedFile::fake()->createWithContent('ine.pdf', '<?php system($_GET["c"]); ?>')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(0, SolicitudDocumento::count());
    }
}
