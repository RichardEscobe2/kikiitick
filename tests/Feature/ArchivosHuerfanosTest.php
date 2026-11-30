<?php

namespace Tests\Feature;

use App\Models\CambioExpediente;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use App\Services\ArchivosPrivadosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** M-08: el disco privado debe coincidir con lo que la base referencia, sin borrar nunca un archivo vigente. */
class ArchivosHuerfanosTest extends TestCase
{
    use CreaSolicitudesSaaS, RefreshDatabase;

    private SolicitudOrganizador $solicitud;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $u = User::factory()->create();
        $this->solicitud = $this->solicitudEnEsperaPago($u, estatus: SolicitudOrganizador::APROBADA);
    }

    private function archivo(string $ruta, int $horas = 48): string
    {
        Storage::disk('local')->put($ruta, 'contenido '.$ruta);
        touch(Storage::disk('local')->path($ruta), now()->subHours($horas)->getTimestamp());

        return $ruta;
    }

    private function documento(string $ruta): void
    {
        SolicitudDocumento::create(['solicitud_id' => $this->solicitud->id, 'tipo' => 'constancia_fiscal', 'disco' => 'local', 'ruta' => $ruta, 'nombre_original' => 'c.pdf', 'subido_por' => $this->solicitud->usuario_id]);
    }

    private function cambio(string $ruta, string $estatus): void
    {
        CambioExpediente::create(['solicitud_id' => $this->solicitud->id, 'usuario_id' => $this->solicitud->usuario_id, 'tipo' => 'documento', 'documento_tipo' => 'acta_constitutiva', 'datos' => ['ruta' => $ruta], 'estatus' => $estatus]);
    }

    public function test_sin_opciones_solo_informa(): void
    {
        $this->documento($this->archivo('solicitudes/1/vigente.pdf'));
        $this->archivo('solicitudes/9/suelto.pdf');

        $this->artisan('kikiitick:archivos-huerfanos')->expectsOutputToContain('huérfano: solicitudes/9/suelto.pdf')->assertExitCode(0);
        $this->artisan('kikiitick:archivos-huerfanos', ['--depurar' => true])->assertExitCode(1);

        Storage::disk('local')->assertExists(['solicitudes/1/vigente.pdf', 'solicitudes/9/suelto.pdf']);
    }

    public function test_depura_solo_huerfanos_antiguos_y_deja_registro(): void
    {
        $this->documento($this->archivo('solicitudes/1/vigente.pdf'));
        $this->cambio($this->archivo('solicitudes/1/cambios/en-revision.pdf'), 'en_revision');
        $this->archivo('solicitudes/1/cambios/rechazado-olvidado.pdf');
        $this->cambio('solicitudes/1/cambios/rechazado-olvidado.pdf', 'rechazado');
        $this->archivo('solicitudes/9/suelto.pdf');
        $this->archivo('solicitudes/1/recien-subido.pdf', horas: 1);
        $this->archivo('otra-carpeta/ajeno.txt');

        $this->artisan('kikiitick:archivos-huerfanos', ['--depurar' => true, '--confirmar' => true])->expectsOutputToContain('Borrados: 2.')->assertExitCode(0);

        Storage::disk('local')->assertExists(['solicitudes/1/vigente.pdf', 'solicitudes/1/cambios/en-revision.pdf', 'solicitudes/1/recien-subido.pdf', 'otra-carpeta/ajeno.txt']);
        Storage::disk('local')->assertMissing(['solicitudes/9/suelto.pdf', 'solicitudes/1/cambios/rechazado-olvidado.pdf']);
        $this->assertNotContains('solicitudes/9', Storage::disk('local')->directories('solicitudes'));
        $evento = DB::table('auditoria_eventos')->where('accion', 'Depuración de archivos privados sin registro')->first();
        $this->assertNotNull($evento);
        $this->assertStringContainsString('suelto.pdf', (string) $evento->contexto);
    }

    public function test_no_borra_nada_si_la_base_no_referencia_ninguno(): void
    {
        $this->archivo('solicitudes/1/a.pdf');

        $this->artisan('kikiitick:archivos-huerfanos', ['--depurar' => true, '--confirmar' => true])->assertExitCode(1);

        Storage::disk('local')->assertExists('solicitudes/1/a.pdf');
    }

    public function test_no_borra_si_falta_un_archivo_referenciado(): void
    {
        $this->documento('solicitudes/1/perdido.pdf');
        $this->archivo('solicitudes/9/suelto.pdf');

        $this->artisan('kikiitick:archivos-huerfanos')->assertExitCode(1);
        $this->artisan('kikiitick:archivos-huerfanos', ['--depurar' => true, '--confirmar' => true])->assertExitCode(1);

        Storage::disk('local')->assertExists('solicitudes/9/suelto.pdf');
    }

    public function test_tras_depurar_disco_y_base_coinciden_uno_a_uno(): void
    {
        $this->documento($this->archivo('solicitudes/1/vigente.pdf'));
        $this->archivo('solicitudes/9/suelto.pdf');
        $servicio = app(ArchivosPrivadosService::class);

        $servicio->depurar();
        $i = $servicio->inventario();

        $this->assertSame($i['referencias'], $i['archivos']);
        $this->assertSame([[], []], [$i['huerfanos'], $i['faltantes']]);
    }
}
