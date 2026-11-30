<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\ClaveDeSiembra;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoPobladoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** C-01: ninguna contraseña vive en el código; rotarlas cierra todas las sesiones. */
class RotacionDeContrasenasTest extends TestCase
{
    use RefreshDatabase;

    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->archivo = (string) tempnam(sys_get_temp_dir(), 'claves');
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        $this->app['env'] = 'testing';
        parent::tearDown();
    }

    private function rotar(array $claves, bool $confirmar = true)
    {
        file_put_contents($this->archivo, json_encode($claves));

        return $this->artisan('kikiitick:rotar-contrasenas', ['--archivo' => $this->archivo] + ($confirmar ? ['--confirmar' => true] : []));
    }

    private function clave(): string
    {
        return 'Aa1-'.Str::random(20);
    }

    public function test_rota_todas_cierra_sesiones_y_anula_codigos(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $b->delete(); // una cuenta eliminada también se rota
        $a->forceFill(['codigo_verificacion' => 'hash', 'codigo_expira_en' => now()->addMinutes(5)])->save();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $a->id, 'payload' => 'x', 'last_activity' => time()]);
        $claves = [$a->correo => $this->clave(), $b->correo => $this->clave()];

        $this->rotar($claves)->expectsOutputToContain('2 contraseña(s) cambiadas')->assertExitCode(0);

        $this->assertTrue(Hash::check($claves[$a->correo], User::find($a->id)->contrasena));
        $this->assertTrue(Hash::check($claves[$b->correo], User::withTrashed()->find($b->id)->contrasena));
        $this->assertNull(User::find($a->id)->codigo_verificacion);
        $this->assertSame(0, DB::table('sessions')->count());
        $this->postJson('/api/login', ['correo' => $a->correo, 'contrasena' => 'password'])->assertUnauthorized();
        $this->postJson('/api/login', ['correo' => $a->correo, 'contrasena' => $claves[$a->correo]])->assertOk();
    }

    public function test_sin_confirmar_solo_valida(): void
    {
        $u = User::factory()->create();

        $this->rotar([$u->correo => $this->clave()], confirmar: false)->expectsOutputToContain('Nada se cambió')->assertExitCode(0);

        $this->assertTrue(Hash::check('password', $u->fresh()->contrasena));
    }

    public function test_todo_o_nada_ante_cuenta_inexistente_clave_debil_o_repetida(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $repetida = $this->clave();

        foreach ([
            [$a->correo => $this->clave(), 'nadie@gmail.com' => $this->clave()],
            [$a->correo => $this->clave(), $b->correo => 'Corta#1'],
            [$a->correo => $repetida, $b->correo => $repetida],
        ] as $caso) {
            $this->rotar($caso)->assertExitCode(1);
        }

        $this->assertTrue(Hash::check('password', $a->fresh()->contrasena));
        $this->assertTrue(Hash::check('password', $b->fresh()->contrasena));
    }

    public function test_fuera_de_pruebas_la_siembra_exige_las_variables_y_no_toca_nada_sin_ellas(): void
    {
        config(['kikitick.siembra.claves' => [], 'kikitick.siembra.clave_inicial' => null]);
        $previo = User::factory()->create();
        $this->app['env'] = 'local';
        // `runningUnitTests()` depende del entorno: con `local` no hay contraseña aleatoria de respaldo.

        try {
            (new DatabaseSeeder)->run();
            $this->fail('La siembra debió detenerse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('KIKITICK_CLAVE_ADMIN', $e->getMessage());
        }

        $this->assertNotNull(User::find($previo->id), 'no se borró ninguna cuenta');
    }

    public function test_en_produccion_no_vale_la_comun_ni_repetir(): void
    {
        $correos = array_column(DatabaseSeeder::USUARIOS_BASE, 0);
        config(['kikitick.siembra.claves' => [], 'kikitick.siembra.clave_inicial' => $this->clave()]);
        $this->app['env'] = 'production';

        $this->assertThrows(fn () => ClaveDeSiembra::paraCuentas($correos), RuntimeException::class, 'KIKITICK_CLAVE_ADMIN');

        $igual = $this->clave();
        config(['kikitick.siembra.claves' => array_fill_keys(['admin', 'organizador', 'taquilla', 'cliente', 'acceso'], $igual)]);
        $this->assertThrows(fn () => ClaveDeSiembra::paraCuentas($correos), RuntimeException::class, 'distinta');

        config(['kikitick.siembra.claves.admin' => 'Debil#12']);
        $this->assertThrows(fn () => ClaveDeSiembra::para('admin'), RuntimeException::class, 'no cumple');
    }

    public function test_cada_cuenta_sembrada_usa_su_variable(): void
    {
        $claves = [];
        foreach (['admin', 'organizador', 'taquilla', 'cliente', 'acceso', 'organizador2', 'taquilla2', 'taquilla3', 'acceso2'] as $alias) {
            $claves[$alias] = $this->clave();
        }
        config(['kikitick.siembra.claves' => $claves]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoPobladoSeeder::class);

        foreach ([...array_column(DatabaseSeeder::USUARIOS_BASE, 0), DemoPobladoSeeder::ORGANIZADOR, ...DemoPobladoSeeder::CAJEROS, DemoPobladoSeeder::PUERTA] as $correo) {
            $this->assertTrue(Hash::check($claves[ClaveDeSiembra::alias($correo)], User::where('correo', $correo)->value('contrasena')), $correo);
        }
    }
}
