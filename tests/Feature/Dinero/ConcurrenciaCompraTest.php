<?php

namespace Tests\Feature\Dinero;

use App\Models\AsientoEvento;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * A-01 con peticiones SIMULTÁNEAS: procesos reales compitiendo contra el mismo MariaDB. SQLite en memoria no comparte
 * datos entre procesos; allí la regla se prueba con peticiones sucesivas (AcaparamientoTest).
 */
class ConcurrenciaCompraTest extends TestCase
{
    use CreaEventosModeloNuevo, DatabaseTruncation;

    protected function setUp(): void
    {
        $motor = getenv('DB_CONNECTION') ?: 'sqlite';
        if (! in_array($motor, ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Requiere MariaDB: varios procesos sobre la misma base.');
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        if ($this->app) {   // sin aplicación cuando la prueba se omite
            $this->truncateDatabaseTables();   // deja la base limpia para las pruebas con transacción
        }
        parent::tearDown();
    }

    public function test_reservas_simultaneas_de_una_persona_no_superan_el_tope(): void
    {
        $r = $this->crearEventoVendible(6, 7);   // 42 butacas, tope 7
        $cliente = User::factory()->create();
        $conexion = config('database.connections.'.config('database.default'));
        $entorno = [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'DB_CONNECTION' => config('database.default'), 'DB_HOST' => (string) $conexion['host'], 'DB_PORT' => (string) $conexion['port'],
            'DB_SOCKET' => (string) ($conexion['unix_socket'] ?? ''), 'DB_DATABASE' => $conexion['database'],
            'DB_USERNAME' => $conexion['username'], 'DB_PASSWORD' => (string) $conexion['password'],
            'LOG_CHANNEL' => 'null', 'LOG_AUDITORIA_PATH' => storage_path('logs/testing/auditoria.log'),
        ];
        DB::disconnect();
        $salida = microtime(true) + 4;   // todos arrancan a la vez

        $resultados = Process::pool(function ($pool) use ($r, $cliente, $entorno, $salida) {
            foreach (array_chunk($r['asientoIds'], 7) as $bloque) {
                $codigo = sprintf(
                    'config(["logging.channels.auditoria.path" => storage_path("logs/testing/auditoria.log")]); time_sleep_until(%F); try { app(App\Services\CompraService::class)->reservarAsientos(App\Models\User::find(%d), %d, [%s]); echo "OK"; } catch (App\Exceptions\CompraException $e) { echo "TOPE"; }',
                    $salida, $cliente->id, $r['evento']->id, implode(',', $bloque)
                );
                $pool->path(base_path())->env($entorno)->timeout(60)->command([PHP_BINARY, 'artisan', 'tinker', '--execute='.$codigo]);
            }
        })->start()->wait();

        foreach ($resultados->collect() as $p) {
            $this->assertMatchesRegularExpression('/OK|TOPE/', $p->output(), $p->output().$p->errorOutput());
        }
        $this->assertSame(7, AsientoEvento::where('estado', 'reservado')->where('reservado_por_usuario_id', $cliente->id)->count());
    }
}
