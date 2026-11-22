<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\Teatro;
use App\Models\User;
use App\Services\LayoutRecintoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** O-04 · RF-28 / RNF-10: portada del evento por archivo (reprocesado con GD) o por enlace. */
class ImagenEventoTest extends TestCase
{
    use RefreshDatabase;

    private User $org;

    private Teatro $teatro;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->org = User::factory()->organizador()->conSuscripcion(10)->create();
        $this->teatro = Teatro::create(['usuario_id' => $this->org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 100]);
        app(LayoutRecintoService::class)->crearInicial($this->teatro, ['tipo' => 'frontal', 'filas' => 3, 'asientos_por_fila' => 4]);
    }

    private function cuerpo(array $extra = []): array
    {
        return array_merge(['teatro_id' => $this->teatro->id, 'titulo' => 'Concierto', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(10)->toDateTimeString()], $extra);
    }

    private function crear(array $extra = [])
    {
        return $this->actingAs($this->org)->post('/api/organizador/eventos', $this->cuerpo($extra), ['Accept' => 'application/json']);
    }

    public function test_sube_png_jpg_y_webp_y_guarda_una_ruta_relativa_reprocesada(): void
    {
        foreach (['p.png', 'p.jpg'] as $nombre) {
            $r = $this->crear(['imagen' => UploadedFile::fake()->image($nombre, 800, 400)])->assertCreated();
            $url = $r->json('evento.imagen_url');
            $this->assertMatchesRegularExpression('#^/storage/eventos/[0-9a-f-]{36}\.(webp|jpg)$#', $url, 'ruta relativa con nombre generado');
            Storage::disk('public')->assertExists('eventos/'.basename($url));
            $this->assertStringNotContainsString('http', $url, 'no depende del dominio');
        }
    }

    public function test_rechaza_pdf_svg_y_un_php_renombrado_a_jpg(): void
    {
        $this->crear(['imagen' => UploadedFile::fake()->createWithContent('a.pdf', str_pad("%PDF-1.4\n", 50 * 1024, ' '))])->assertStatus(422)->assertJsonValidationErrors('imagen');
        $this->crear(['imagen' => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])->assertStatus(422)->assertJsonValidationErrors('imagen');
        $this->crear(['imagen' => UploadedFile::fake()->createWithContent('a.jpg', '<?php system($_GET["c"]); ?>')])->assertStatus(422)->assertJsonValidationErrors('imagen');
        $this->assertSame([], Storage::disk('public')->allFiles('eventos'));
    }

    public function test_el_limite_es_de_5_mb(): void
    {
        $this->crear(['imagen' => UploadedFile::fake()->image('g.jpg')->size(5121)])->assertStatus(422)->assertJsonPath('errors.imagen.0', 'La imagen no puede pesar más de 5 MB.');
        $this->crear(['imagen' => UploadedFile::fake()->image('ok.jpg', 300, 300)->size(5000)])->assertCreated();
    }

    public function test_el_enlace_debe_ser_http_o_https_y_no_se_mezcla_con_el_archivo(): void
    {
        $this->crear(['imagen_url' => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors('imagen_url');
        $this->crear(['imagen_url' => 'ftp://e.com/i.jpg'])->assertStatus(422)->assertJsonValidationErrors('imagen_url');
        $this->crear(['imagen_url' => 'https://e.com/i.jpg'])->assertCreated()->assertJsonPath('evento.imagen_url', 'https://e.com/i.jpg');
        $this->crear(['imagen_url' => 'https://e.com/i.jpg', 'imagen' => UploadedFile::fake()->image('a.png')])->assertStatus(422)->assertJsonValidationErrors('imagen_url');
    }

    public function test_reemplazar_la_imagen_borra_la_anterior_y_pasar_a_enlace_tambien(): void
    {
        $id = $this->crear(['imagen' => UploadedFile::fake()->image('a.png', 400, 400)])->assertCreated()->json('evento.id');
        $primera = basename(Evento::findOrFail($id)->imagen_url);
        Storage::disk('public')->assertExists("eventos/{$primera}");

        $editar = fn (array $extra) => $this->actingAs($this->org)->post("/api/organizador/eventos/{$id}", array_merge($this->cuerpo(['estatus' => 'borrador']), ['_method' => 'PUT'], $extra), ['Accept' => 'application/json']);

        $editar(['imagen' => UploadedFile::fake()->image('b.png', 400, 400)])->assertOk();
        $segunda = basename(Evento::findOrFail($id)->imagen_url);
        $this->assertNotSame($primera, $segunda);
        Storage::disk('public')->assertMissing("eventos/{$primera}");
        Storage::disk('public')->assertExists("eventos/{$segunda}");

        $editar(['imagen_url' => 'https://e.com/otra.jpg'])->assertOk();
        Storage::disk('public')->assertMissing("eventos/{$segunda}");
        $this->assertSame([], Storage::disk('public')->allFiles('eventos'), 'sin huérfanos');
    }

    public function test_editar_sin_tocar_la_imagen_conserva_la_actual_incluida_una_ruta_propia(): void
    {
        $id = $this->crear(['imagen' => UploadedFile::fake()->image('a.png', 400, 400)])->json('evento.id');
        $url = Evento::findOrFail($id)->imagen_url;

        // El cliente reenvía la ruta relativa que le dimos: debe aceptarse y no borrar el archivo.
        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$id}", $this->cuerpo(['estatus' => 'borrador', 'imagen_url' => $url]))->assertOk();
        Storage::disk('public')->assertExists('eventos/'.basename($url));
        $this->actingAs($this->org)->putJson("/api/organizador/eventos/{$id}", $this->cuerpo(['estatus' => 'borrador']))->assertOk();
        $this->assertSame($url, Evento::findOrFail($id)->imagen_url);
    }
}
