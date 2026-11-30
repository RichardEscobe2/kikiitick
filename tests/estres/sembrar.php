<?php

/**
 * Datos sintéticos de la Ola 3. Solo para el entorno aislado: se niega fuera del host de pruebas.
 * Crea la preventa (4 eventos de ~940 butacas), el evento de puerta con boletos pagados, compradores, escáneres y
 * sesiones ya abiertas; deja las credenciales de la prueba en storage/app/ola3/datos.json (dentro del contenedor).
 */

use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\Suscripcion;
use App\Models\Taquilla;
use App\Models\Teatro;
use App\Models\User;
use App\Services\CompraService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Store;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (parse_url((string) config('app.url'), PHP_URL_HOST) !== 'ola3.kikiitick.test') {
    fwrite(STDERR, "Este sembrado solo corre en el entorno aislado de la Ola 3.\n");
    exit(1);
}

$compradores = (int) (getenv('OLA3_COMPRADORES') ?: 1500);
Artisan::call('db:seed', ['--force' => true]);
Artisan::call('db:seed', ['--class' => 'DemoPobladoSeeder', '--force' => true]);

$organizador = User::where('correo', DatabaseSeeder::USUARIOS_BASE[1][0])->firstOrFail();

$sembrador = new class extends DatabaseSeeder
{
    /** @return array{0:Teatro,1:array<string,int>} */
    public function preventa(User $organizador): array
    {
        $teatro = $this->crearRecinto($organizador, [
            'nombre' => 'Foro de Preventa', 'ubicacion' => 'Entorno de pruebas', 'ciudad' => 'Texcoco', 'filas_totales' => 26,
            'asientos_por_fila' => 36, 'pasillos_slots' => [12, 26], 'posicion_escenario' => 'arriba',
        ], [
            ['nombre_zona' => 'Diamante', 'nivel_proximidad' => '1x', 'fila_inicio' => 'A', 'fila_fin' => 'H'],
            ['nombre_zona' => 'Preferente', 'nivel_proximidad' => '2x', 'fila_inicio' => 'I', 'fila_fin' => 'Q'],
            ['nombre_zona' => 'General', 'nivel_proximidad' => '3x', 'fila_inicio' => 'R', 'fila_fin' => 'Z'],
        ]);
        $teatro->update(['suscripcion_id' => Suscripcion::where('usuario_id', $organizador->id)->value('id')]);
        $eventos = [];
        foreach (['preventa1', 'preventa2', 'preventa3', 'preventa4', 'puerta', 'puerta2', 'pagos'] as $i => $clave) {
            $eventos[$clave] = $this->crearEvento($teatro->fresh(), [
                'titulo' => 'Ola 3 · '.$clave, 'descripcion' => 'Evento sintético de pruebas de carga.', 'imagen_url' => '',
                'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(15 + $i),
            ], ['Diamante' => 900.00, 'Preferente' => 600.00, 'General' => 300.00])->id;
        }

        return [$teatro, $eventos];
    }
};
[$teatro, $eventos] = $sembrador->preventa($organizador);

$hash = Hash::make((string) getenv('OLA3_CLAVE'));
$alta = function (string $correo, string $rol, array $extra = []) use ($hash): User {
    return User::forceCreate(['nombre' => ucfirst(Str::before($correo, '@')), 'correo' => $correo, 'contrasena' => $hash,
        'rol' => $rol, 'correo_verificado_at' => now()] + $extra);
};
$taquilla = Taquilla::create(['teatro_id' => $teatro->id, 'nombre' => 'Caja de pruebas', 'activa' => true]);
$cajero = $alta('cajero@ola3.kikiitick.test', 'vendedor', ['organizador_padre_id' => $organizador->id, 'taquilla_id' => $taquilla->id]);
$escaneres = [];
for ($i = 1; $i <= 30; $i++) {
    $escaneres[] = $alta("puerta{$i}@ola3.kikiitick.test", 'acceso', ['organizador_padre_id' => $organizador->id]);
}
$filas = [];
for ($i = 1; $i <= $compradores; $i++) {
    $filas[] = ['nombre' => "Carga {$i}", 'correo' => "carga{$i}@ola3.kikiitick.test", 'contrasena' => $hash, 'rol' => 'cliente',
        'correo_verificado_at' => now()];
}
foreach (array_chunk($filas, 500) as $lote) {
    DB::table('usuarios')->insert($lote);
}

// Boletos de puerta: venta de mostrador real (butaca, línea y acceso firmado).
$compra = app(CompraService::class);
foreach (['puerta', 'puerta2'] as $clave) {
    $butacas = AsientoEvento::where('evento_id', $eventos[$clave])->whereNotNull('zona_evento_id')->pluck('asiento_id')->all();
    foreach (array_chunk($butacas, 7) as $grupo) {
        $compra->comprarEnTaquilla($cajero, $eventos[$clave], $grupo, 'efectivo');
    }
}
$boletos = Acceso::whereIn('clave_evento', [(string) $eventos['puerta'], (string) $eventos['puerta2']])->get(['token_qr', 'clave_evento'])
    ->map(fn ($a) => ['t' => $a->token_qr, 'e' => (int) $a->clave_evento])->all();

// Sesiones abiertas (como quien ya inició sesión antes de la preventa). Mismo formato que escribe el framework.
$nombreCookie = config('session.cookie');
$cifrar = fn (string $nombre, string $valor) => app('encrypter')->encrypt(CookieValuePrefix::create($nombre, app('encrypter')->getKey()).$valor, false);
$sesion = function (User $u) use ($nombreCookie, $cifrar): array {
    // Un manejador por sesión: el de base de datos recuerda si la fila ya existe y solo insertaría la primera.
    $manejador = new DatabaseSessionHandler(DB::connection(), config('session.table'), (int) config('session.lifetime'), app());
    $s = new Store($nombreCookie, $manejador, Str::random(40), config('session.serialization', 'php'));
    $s->start();
    $s->put(Auth::guard('web')->getName(), $u->id);
    $s->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($u->contrasena));
    $s->regenerateToken();
    $s->save();

    return ['u' => $u->id, 'c' => $nombreCookie.'='.rawurlencode($cifrar($nombreCookie, $s->getId())), 'x' => $cifrar('XSRF-TOKEN', $s->token())];
};
$datos = [
    'eventos' => $eventos,
    'boletos' => $boletos,
    'compradores' => User::where('correo', 'like', 'carga%@ola3.kikiitick.test')->orderBy('id')->get()->map($sesion)->all(),
    'escaneres' => array_map($sesion, $escaneres),
    'cuentas' => User::whereIn('correo', array_column(DatabaseSeeder::USUARIOS_BASE, 0))->orWhere('correo', 'like', '%+organizador2@%')
        ->orWhere('correo', 'cajero@ola3.kikiitick.test')->get()->map(fn (User $u) => ['correo' => $u->correo, 'rol' => $u->rol] + $sesion($u))->all(),
];
@mkdir('/var/www/html/storage/app/ola3', 0700, true);
file_put_contents('/var/www/html/storage/app/ola3/datos.json', json_encode($datos));
echo 'Sembrado: '.count($datos['compradores']).' compradores, '.count($escaneres).' escáneres, '.count($boletos)." boletos de puerta.\n";
