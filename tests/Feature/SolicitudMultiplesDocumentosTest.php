<?php

namespace Tests\Feature;

use App\Models\SolicitudDocumento;
use App\Models\User;
use App\Rules\ArchivoDocumentoReal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** Varios PDF en una solicitud de organizador: todos quedan guardados y visibles para el cliente y para el administrador. */
class SolicitudMultiplesDocumentosTest extends TestCase
{
    use CreaSolicitudesSaaS, RefreshDatabase;

    private User $cliente;

    private $solicitud;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->cliente = User::factory()->create();
        $this->solicitud = $this->solicitudEnEsperaPago($this->cliente, [28000], 6, 'pendiente_cotizacion');
    }

    /** Un PDF con contenido real: el servidor lee la firma del archivo, uno vacío de `fake()->create()` se rechazaría. */
    private function pdf(string $nombre, int $kb): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, str_pad("%PDF-1.4\n", $kb * 1024, ' '));
    }

    private function subir(string $tipo, UploadedFile $archivo)
    {
        return $this->actingAs($this->cliente)->post("/api/solicitudes-organizador/{$this->solicitud->id}/documentos", ['tipo' => $tipo, 'archivo' => $archivo], ['Accept' => 'application/json']);
    }

    public function test_dos_pdf_y_una_imagen_se_guardan_y_los_ven_el_cliente_y_el_administrador(): void
    {
        $this->subir('constancia_fiscal', $this->pdf('constancia.pdf', 500))->assertCreated();
        $this->subir('identificacion_oficial', UploadedFile::fake()->image('ine.jpg'))->assertCreated();
        $this->subir('acta_constitutiva', $this->pdf('acta.pdf', 3 * 1024))->assertCreated();

        $docs = SolicitudDocumento::where('solicitud_id', $this->solicitud->id)->get();
        $this->assertEqualsCanonicalizing(['constancia.pdf', 'ine.jpg', 'acta.pdf'], $docs->pluck('nombre_original')->all());
        $docs->each(fn ($d) => Storage::disk('local')->assertExists($d->ruta));
        $this->assertCount(3, $docs->pluck('ruta')->unique(), 'cada documento tiene su propio archivo');

        $nombres = fn (array $lista) => collect($lista)->pluck('nombre_original')->sort()->values()->all();
        $esperados = ['acta.pdf', 'constancia.pdf', 'ine.jpg'];
        $this->assertSame($esperados, $nombres($this->actingAs($this->cliente)->getJson("/api/solicitudes-organizador/{$this->solicitud->id}")->assertOk()->json('documentos')));
        $admin = User::factory()->create(['rol' => 'admin']);
        $this->assertSame($esperados, $nombres($this->actingAs($admin)->getJson("/api/admin/solicitudes-organizador/{$this->solicitud->id}")->assertOk()->json('documentos')));
        foreach ($docs as $d) {
            $this->actingAs($admin)->getJson("/api/solicitudes-organizador/{$this->solicitud->id}/documentos/{$d->id}/enlace")->assertOk();
        }
    }

    public function test_diez_megas_se_aceptan_y_un_archivo_mayor_se_rechaza_con_un_motivo_claro(): void
    {
        $this->subir('constancia_fiscal', $this->pdf('justo.pdf', ArchivoDocumentoReal::MAX_KB))->assertCreated();
        $this->subir('acta_constitutiva', $this->pdf('grande.pdf', ArchivoDocumentoReal::MAX_KB + 1))
            ->assertStatus(422)->assertJsonPath('errors.archivo.0', ArchivoDocumentoReal::AVISO_TAMANO);
        $this->assertSame(1, SolicitudDocumento::count());
    }

    public function test_si_php_descarta_el_archivo_la_respuesta_lo_explica(): void
    {
        $descartado = new UploadedFile($this->pdf('x.pdf', 1)->getRealPath(), 'x.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->subir('constancia_fiscal', $descartado)->assertStatus(422)->assertJsonPath('errors.archivo.0', ArchivoDocumentoReal::AVISO_NO_RECIBIDO);
        $this->assertSame(0, SolicitudDocumento::count());
    }

    /** Regresión: con los valores por defecto de PHP (2 MB) los documentos se perdían en producción. */
    public function test_los_limites_de_php_de_la_aplicacion_y_de_nginx_cubren_el_tope_por_archivo(): void
    {
        $ini = parse_ini_file(base_path('docker/php/uploads.ini'));
        $bytes = fn (string $v) => (int) $v * 1024 * 1024;
        $porArchivo = ArchivoDocumentoReal::MAX_KB * 1024;
        $porPeticion = (int) config('kikitick.payload_max_multipart_bytes');

        $this->assertGreaterThan($porArchivo, $bytes($ini['upload_max_filesize']));
        $this->assertGreaterThan($bytes($ini['upload_max_filesize']), $bytes($ini['post_max_size']));
        $this->assertLessThanOrEqual($porPeticion, $bytes($ini['post_max_size']));
        $this->assertMatchesRegularExpression('/client_max_body_size 12m;/', file_get_contents(base_path('docker/nginx/kikiitick/sitio.conf')));
        $this->assertStringContainsString('docker/php/uploads.ini /usr/local/etc/php/conf.d/', file_get_contents(base_path('Dockerfile')));
    }
}
