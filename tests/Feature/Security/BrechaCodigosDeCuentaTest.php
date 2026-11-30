<?php

namespace Tests\Feature\Security;

use App\Mail\CodigoVerificacionMail;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use App\Services\CodigoCuentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Intentos de explotar H-01 (códigos de activación y recuperación) y sus derivados: 500 sin `Accept` en la API y
 * venta de taquilla por encima del tope del evento. Todos deben quedar bloqueados.
 */
class BrechaCodigosDeCuentaTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private const CLAVE = 'Segura#2026x';

    private int $ip = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Cada petición desde otra IP: el atacante esquiva el límite por IP y solo queda el contador del código. */
    private function desdeOtraIp(string $url, array $datos)
    {
        $this->ip++;

        return $this->withServerVariables(['REMOTE_ADDR' => "10.20.{$this->ip}.1"])->postJson($url, $datos);
    }

    private function ultimoCodigo(): string
    {
        return Mail::queued(CodigoVerificacionMail::class)->last()->codigo;
    }

    private function otro(string $codigo): string
    {
        return $codigo === '000000' ? '000001' : '000000';
    }

    private function registrar(string $correo = 'nueva@gmail.com'): User
    {
        $this->postJson('/api/registro', [
            'nombre' => 'Persona Nueva', 'correo' => $correo, 'contrasena' => self::CLAVE,
            'contrasena_confirmation' => self::CLAVE, 'acepta_terminos' => true,
        ])->assertCreated();

        return User::where('correo', $correo)->firstOrFail();
    }

    private function fila(User $u): object
    {
        return DB::table('usuarios')->where('id', $u->id)->first();
    }

    // ───────── Almacenamiento y respuestas ─────────

    public function test_el_codigo_se_guarda_con_hash_y_nunca_viaja_en_las_respuestas(): void
    {
        $r = $this->postJson('/api/registro', [
            'nombre' => 'Persona Nueva', 'correo' => 'nueva@gmail.com', 'contrasena' => self::CLAVE,
            'contrasena_confirmation' => self::CLAVE, 'acepta_terminos' => true,
        ])->assertCreated();

        $codigo = $this->ultimoCodigo();
        $fila = $this->fila(User::firstOrFail());
        $this->assertNotSame($codigo, $fila->codigo_verificacion);
        $this->assertTrue(Hash::check($codigo, $fila->codigo_verificacion));
        $this->assertSame('activacion', $fila->codigo_proposito);
        foreach (['codigo_verificacion', 'codigo_intentos', 'codigo_proposito', 'codigo_expira_en', $codigo, $fila->codigo_verificacion] as $secreto) {
            $this->assertStringNotContainsString($secreto, $r->getContent());
        }
    }

    public function test_un_codigo_heredado_en_texto_plano_no_sirve(): void
    {
        $u = User::factory()->create(['correo' => 'vieja@gmail.com', 'correo_verificado_at' => null]);
        DB::table('usuarios')->where('id', $u->id)->update(['codigo_verificacion' => '123456', 'codigo_proposito' => 'activacion', 'codigo_expira_en' => now()->addMinutes(5)]);

        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => 'vieja@gmail.com', 'codigo' => '123456'])->assertStatus(422);
        $this->assertNull($u->fresh()->correo_verificado_at);
    }

    // ───────── Fuerza bruta ─────────

    public function test_al_quinto_fallo_el_codigo_se_destruye_aunque_se_cambie_de_ip(): void
    {
        $u = $this->registrar();
        $bueno = $this->ultimoCodigo();

        for ($i = 1; $i <= 4; $i++) {
            $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $u->correo, 'codigo' => $this->otro($bueno)])
                ->assertStatus(422)->assertJsonPath('message', CodigoCuentaService::MENSAJE_INVALIDO);
        }
        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $u->correo, 'codigo' => $this->otro($bueno)])
            ->assertStatus(422)->assertJsonPath('message', CodigoCuentaService::MENSAJE_AGOTADO);

        $this->assertNull($this->fila($u)->codigo_verificacion);
        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $u->correo, 'codigo' => $bueno])->assertStatus(422);
        $this->assertNull($u->fresh()->correo_verificado_at);
    }

    public function test_el_contador_agotado_rechaza_incluso_el_codigo_correcto(): void
    {
        $u = $this->registrar();
        DB::table('usuarios')->where('id', $u->id)->update(['codigo_intentos' => 5]);

        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $u->correo, 'codigo' => $this->ultimoCodigo()])->assertStatus(422);
        $this->assertNull($u->fresh()->correo_verificado_at);
    }

    public function test_la_recuperacion_de_contrasena_tiene_el_mismo_tope(): void
    {
        $admin = User::factory()->admin()->create(['correo' => 'jefa@gmail.com', 'contrasena' => self::CLAVE]);
        $this->postJson('/api/forgot-password', ['correo' => $admin->correo])->assertOk();
        $bueno = $this->ultimoCodigo();
        $cambio = ['correo' => $admin->correo, 'contrasena' => 'Robada#2026x', 'contrasena_confirmation' => 'Robada#2026x'];

        for ($i = 0; $i < 5; $i++) {
            $this->desdeOtraIp('/api/reset-password', $cambio + ['codigo' => $this->otro($bueno)])->assertStatus(422);
        }
        $this->desdeOtraIp('/api/reset-password', $cambio + ['codigo' => $bueno])->assertStatus(422);
        $this->assertTrue(Hash::check(self::CLAVE, $admin->fresh()->contrasena));
    }

    public function test_pedir_otro_codigo_exige_esperar_60_segundos_exista_o_no_la_cuenta(): void
    {
        $u = $this->registrar();

        foreach ([$u->correo, 'nadie@gmail.com'] as $correo) {
            if ($correo !== $u->correo) {
                $this->desdeOtraIp('/api/enviar-codigo', ['correo' => $correo])->assertOk();
            }
            $this->desdeOtraIp('/api/enviar-codigo', ['correo' => $correo])->assertStatus(429)->assertJsonStructure(['message', 'reenviar_en']);
        }
        Mail::assertQueued(CodigoVerificacionMail::class, 1);

        $this->travel(61)->seconds();
        $this->desdeOtraIp('/api/enviar-codigo', ['correo' => $u->correo])->assertOk();
        Mail::assertQueued(CodigoVerificacionMail::class, 2);
    }

    public function test_hay_un_tope_de_envios_por_hora_y_cuenta(): void
    {
        $u = User::factory()->create(['correo' => 'tope@gmail.com']);

        for ($i = 0; $i < CodigoCuentaService::ENVIOS_POR_HORA; $i++) {
            $this->desdeOtraIp('/api/forgot-password', ['correo' => $u->correo])->assertOk();
            $this->travel(61)->seconds();
        }
        $this->desdeOtraIp('/api/forgot-password', ['correo' => $u->correo])->assertStatus(429);
        Mail::assertQueued(CodigoVerificacionMail::class, CodigoCuentaService::ENVIOS_POR_HORA);
    }

    // ───────── Cierre de la puerta de entrada ─────────

    public function test_verificar_codigo_jamas_entra_en_una_cuenta_admin_ya_verificada(): void
    {
        $admin = User::factory()->admin()->create(['correo' => 'jefa@gmail.com']);

        // Ni pidiéndolo por el reenvío…
        $this->desdeOtraIp('/api/enviar-codigo', ['correo' => $admin->correo])->assertOk();
        Mail::assertNothingOutgoing();

        // …ni usando un código de recuperación válido…
        $this->desdeOtraIp('/api/forgot-password', ['correo' => $admin->correo])->assertOk();
        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $admin->correo, 'codigo' => $this->ultimoCodigo()])->assertStatus(422);

        // …ni con un código de activación plantado en la base.
        DB::table('usuarios')->where('id', $admin->id)->update(['codigo_verificacion' => Hash::make('654321'), 'codigo_proposito' => 'activacion', 'codigo_intentos' => 0, 'codigo_expira_en' => now()->addMinutes(5)]);
        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $admin->correo, 'codigo' => '654321'])
            ->assertStatus(422)->assertJsonPath('message', CodigoCuentaService::MENSAJE_INVALIDO)->assertJsonMissingPath('user');

        $this->assertGuest();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_activar_la_cuenta_no_inicia_sesion_y_despues_se_entra_con_contrasena(): void
    {
        $u = $this->registrar();
        $codigo = $this->ultimoCodigo();

        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $u->correo, 'codigo' => $codigo])->assertOk()->assertJsonMissingPath('user');

        $this->assertNotNull($u->fresh()->correo_verificado_at);
        $this->assertGuest();
        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $u->correo, 'codigo' => $codigo])->assertStatus(422); // un solo uso
        $this->desdeOtraIp('/api/login', ['correo' => $u->correo, 'contrasena' => self::CLAVE])->assertOk();
        $this->assertAuthenticatedAs($u->fresh());
    }

    public function test_cada_codigo_sirve_solo_para_su_proposito_y_vence(): void
    {
        $u = $this->registrar();
        $activacion = $this->ultimoCodigo();
        $cambio = ['correo' => $u->correo, 'contrasena' => 'Nueva#2026xx', 'contrasena_confirmation' => 'Nueva#2026xx'];

        $this->desdeOtraIp('/api/reset-password', $cambio + ['codigo' => $activacion])->assertStatus(422);
        $this->travel(11)->minutes();
        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => $u->correo, 'codigo' => $activacion])->assertStatus(422);

        $this->desdeOtraIp('/api/forgot-password', ['correo' => $u->correo])->assertOk();
        $this->desdeOtraIp('/api/reset-password', $cambio + ['codigo' => $this->ultimoCodigo()])->assertOk();
        $this->assertGuest();
    }

    public function test_una_cuenta_inexistente_responde_igual_que_un_codigo_equivocado(): void
    {
        $this->desdeOtraIp('/api/verificar-codigo', ['correo' => 'nadie@gmail.com', 'codigo' => '123456'])
            ->assertStatus(422)->assertJsonPath('message', CodigoCuentaService::MENSAJE_INVALIDO);
        $this->desdeOtraIp('/api/reset-password', ['correo' => 'nadie@gmail.com', 'codigo' => '123456', 'contrasena' => 'Nueva#2026xx', 'contrasena_confirmation' => 'Nueva#2026xx'])
            ->assertStatus(422)->assertJsonPath('message', CodigoCuentaService::MENSAJE_INVALIDO);
    }

    // ───────── API sin cabecera Accept ─────────

    public function test_sin_sesion_y_sin_accept_la_api_responde_401_en_json(): void
    {
        foreach (['/api/user', '/api/mis-boletos', '/api/notificaciones', '/api/admin/usuarios', '/api/organizador/eventos', '/api/pos/contexto'] as $url) {
            $this->get($url)->assertStatus(401)->assertHeader('content-type', 'application/json')->assertJsonPath('message', 'Unauthenticated.');
        }
        $this->call('POST', '/api/boletos/comprar-pos', [], [], [], ['HTTP_ACCEPT' => 'text/html'])->assertStatus(401);
    }

    // ───────── Taquilla ─────────

    public function test_la_taquilla_respeta_el_tope_de_boletos_del_evento(): void
    {
        $r = $this->crearEventoVendible(2, 5, 200, 0);
        $r['evento']->update(['max_boletos_por_orden' => 2]);
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja 1', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        $vender = fn (int $n) => $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', [
            'evento_id' => $r['evento']->id, 'asiento_ids' => array_slice($r['asientoIds'], 0, $n), 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com',
        ]);

        $vender(3)->assertStatus(422)->assertJsonPath('message', 'Este evento permite máximo 2 boleto(s) por orden.');
        $vender(8)->assertStatus(422)->assertJsonValidationErrorFor('asiento_ids');
        $this->assertSame(0, Venta::count());
        $vender(2)->assertCreated();
    }

    // ───────── Android App Links ─────────

    public function test_assetlinks_se_publica_para_la_app_y_nginx_lo_sirve_como_json(): void
    {
        $d = json_decode((string) file_get_contents(public_path('.well-known/assetlinks.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('mx.edu.uptex.kikiitick', $d[0]['target']['package_name']);
        $this->assertSame(['delegate_permission/common.handle_all_urls'], $d[0]['relation']);
        $this->assertMatchesRegularExpression('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $d[0]['target']['sha256_cert_fingerprints'][0]);
        $this->assertStringContainsString('location = /.well-known/assetlinks.json', (string) file_get_contents(base_path('docker/nginx/kikiitick/sitio.conf')));
    }
}
