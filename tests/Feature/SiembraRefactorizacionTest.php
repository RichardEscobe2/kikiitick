<?php

namespace Tests\Feature;

use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\Suscripcion;
use App\Models\Teatro;
use App\Models\User;
use App\Support\ClaveDeSiembra;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** La siembra de demostración refleja el modelo nuevo: suscripción vigente, personal de puerta y factorías por rol. */
class SiembraRefactorizacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');   // la siembra escribe los documentos de demostración
    }

    public function test_factorias_de_rol_vendedor_y_acceso(): void
    {
        $this->assertSame('vendedor', User::factory()->vendedor()->create()->rol);
        $this->assertSame('acceso', User::factory()->acceso()->create()->rol);
    }

    public function test_siembra_crea_suscripcion_vigente_vinculada_a_todos_los_recintos_del_organizador(): void
    {
        $this->seed(DatabaseSeeder::class);

        $org = User::where('correo', 'ricardoescobedopereda+organizador@gmail.com')->firstOrFail();
        $susc = Suscripcion::where('usuario_id', $org->id)->firstOrFail();

        $this->assertSame('activa', $susc->estatus);
        $this->assertTrue($susc->vigente_hasta->isFuture());
        $this->assertSame('25.00', $susc->comision_por_boleto, 'coincide con la comisión que ya usan los eventos sembrados');
        $this->assertSame(3, Teatro::where('usuario_id', $org->id)->count());
        $this->assertSame(3, Teatro::where('suscripcion_id', $susc->id)->count());
        $this->assertSame(
            ['Arena Neza', 'Foro Shakespeare', 'Teatro Metropólitan'],
            Teatro::where('usuario_id', $org->id)->orderBy('nombre')->pluck('nombre')->all(),
        );
    }

    public function test_siembra_incluye_personal_de_acceso_del_organizador_y_datos_fiscales_del_cliente(): void
    {
        $this->seed(DatabaseSeeder::class);

        $org = User::where('correo', 'ricardoescobedopereda+organizador@gmail.com')->firstOrFail();
        $acceso = User::where('correo', 'ricardoescobedopereda+acceso@gmail.com')->firstOrFail();
        $this->assertSame('acceso', $acceso->rol);
        $this->assertSame($org->id, $acceso->organizador_padre_id);

        $cliente = User::where('correo', 'ricardoescobedopereda+cliente@gmail.com')->firstOrFail();
        $this->assertSame('XAXX010101000', $cliente->datosFiscales->rfc);
    }

    public function test_la_siembra_deja_exactamente_las_cinco_cuentas_con_alias_verificadas_y_cada_rol_con_lo_suyo(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(
            ['acceso' => 'ricardoescobedopereda+acceso@gmail.com', 'admin' => 'ricardoescobedopereda+admin@gmail.com', 'cliente' => 'ricardoescobedopereda+cliente@gmail.com',
                'organizador' => 'ricardoescobedopereda+organizador@gmail.com', 'vendedor' => 'ricardoescobedopereda+taquilla@gmail.com'],
            User::orderBy('rol')->pluck('correo', 'rol')->sortKeys()->all(),
        );
        $this->assertSame(0, User::whereNull('correo_verificado_at')->count());
        $this->assertTrue(Hash::check(ClaveDeSiembra::para('admin'), User::where('rol', 'admin')->value('contrasena')));

        $org = User::where('rol', 'organizador')->firstOrFail();
        $cajero = User::where('rol', 'vendedor')->firstOrFail();
        $this->assertSame($org->id, $cajero->organizador_padre_id);
        $this->assertNotNull($cajero->taquilla_id);
    }

    public function test_la_siembra_entrega_el_expediente_aprobado_del_organizador_con_documentos_privados(): void
    {
        $this->seed(DatabaseSeeder::class);
        $org = User::where('rol', 'organizador')->firstOrFail();

        $r = $this->actingAs($org)->getJson('/api/perfil/expediente')->assertOk();

        $r->assertJsonPath('data.fiscales.rfc', 'PMO010101AB1');
        $this->assertCount(5, $r->json('data.documentos'));
        $this->assertSame(['verificado'], collect($r->json('data.documentos'))->pluck('estatus')->unique()->values()->all());
        $solicitud = SolicitudOrganizador::firstOrFail();
        $this->assertSame(3, $solicitud->recintos()->whereNotNull('teatro_generado_id')->count());
        $this->assertSame($solicitud->id, Suscripcion::firstOrFail()->solicitud_id);
        foreach (SolicitudDocumento::all() as $d) {
            Storage::disk('local')->assertExists($d->ruta);
            $this->assertStringStartsWith('%PDF', (string) Storage::disk('local')->get($d->ruta));
        }
    }
}
