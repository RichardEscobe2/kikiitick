<?php

namespace Tests\Feature\Security;

use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use App\Notifications\IntentosDeAccesoNotification;
use App\Services\BloqueoCuentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M-03 (segundo factor y freno por cuenta) y B-01 (respuestas que no revelan qué correos existen). */
class SegundoFactorYBloqueoTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura#2026';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        config(['kikitick.segundo_factor' => 'obligatorio', 'kikitick.auth_throttle_por_minuto' => 1000]);
    }

    private function usuario(array $extra = []): User
    {
        return User::factory()->create(['correo' => 'ana@example.com', 'contrasena' => Hash::make(self::CLAVE)] + $extra);
    }

    private function entrar(string $clave = self::CLAVE, string $correo = 'ana@example.com', string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/login', ['correo' => $correo, 'contrasena' => $clave]);
    }

    private function codigoEnviado(): string
    {
        return Mail::queued(CodigoVerificacionMail::class)->last()->codigo;
    }

    public static function privilegiados(): array
    {
        return ['administrador' => ['admin'], 'organizador' => ['organizador']];
    }

    #[DataProvider('privilegiados')]
    public function test_la_contrasena_sola_no_abre_la_sesion(string $rol): void
    {
        $u = $this->usuario(['rol' => $rol, 'estatus_organizador' => $rol === 'organizador' ? 'aprobado' : 'ninguno']);

        $r = $this->entrar()->assertStatus(202)->assertJsonPath('requiere_segundo_factor', true)->assertJsonMissingPath('user');
        $this->assertGuest('web');
        $codigo = $this->codigoEnviado();
        $this->assertStringNotContainsString($codigo, $r->getContent());

        $desafio = $r->json('desafio');
        $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $codigo === '000000' ? '000001' : '000000'])->assertStatus(422);
        $this->assertGuest('web');
        $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $codigo])->assertOk()->assertJsonPath('user.id', $u->id);
        $this->assertAuthenticatedAs($u, 'web');

        // El desafío y el código sirven una sola vez.
        $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $codigo])->assertStatus(401);
    }

    public function test_cliente_cajero_y_puerta_entran_como_siempre(): void
    {
        foreach (['cliente', 'vendedor', 'acceso'] as $i => $rol) {
            User::factory()->create(['correo' => "r{$i}@example.com", 'rol' => $rol, 'contrasena' => Hash::make(self::CLAVE)]);
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $this->entrar(correo: "r{$i}@example.com")->assertOk()->assertJsonPath('user.rol', $rol);
        }
        Mail::assertNothingOutgoing();
    }

    public function test_cinco_codigos_equivocados_lo_anulan_y_se_puede_pedir_otro(): void
    {
        $this->usuario(['rol' => 'admin']);
        $desafio = $this->entrar()->json('desafio');
        $bueno = $this->codigoEnviado();
        $malo = $bueno === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $malo])->assertStatus(422);
        }
        $this->travel(61)->seconds();
        $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $bueno])->assertStatus(422);

        $this->postJson('/api/login/reenviar-codigo', ['desafio' => $desafio])->assertOk();
        $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $this->codigoEnviado()])->assertOk();
    }

    public function test_repetir_el_acceso_en_menos_de_un_minuto_conserva_el_codigo_enviado(): void
    {
        $this->usuario(['rol' => 'admin']);
        $this->entrar()->assertStatus(202);
        $desafio = $this->entrar()->assertStatus(202)->json('desafio');

        Mail::assertQueuedCount(1);
        $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $this->codigoEnviado()])->assertOk();
    }

    public function test_el_desafio_muere_si_cambia_la_contrasena(): void
    {
        $u = $this->usuario(['rol' => 'admin']);
        $desafio = $this->entrar()->json('desafio');
        $u->update(['contrasena' => Hash::make('OtraClave#2027')]);

        $this->postJson('/api/login/segundo-factor', ['desafio' => $desafio, 'codigo' => $this->codigoEnviado()])->assertStatus(401);
        $this->assertGuest('web');
    }

    public function test_el_modo_automatico_lo_exige_solo_en_produccion_y_hay_salida_de_emergencia(): void
    {
        $this->usuario(['rol' => 'admin']);
        config(['kikitick.segundo_factor' => 'auto']);
        $this->entrar()->assertOk();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        config(['kikitick.segundo_factor' => 'desactivado']);
        $this->entrar()->assertOk();
    }

    // ───────── Freno por cuenta ─────────

    public function test_desde_direcciones_distintas_la_cuenta_responde_429_y_avisa_a_su_titular(): void
    {
        $u = $this->usuario();
        for ($i = 1; $i <= BloqueoCuentaService::FALLOS_PERMITIDOS; $i++) {
            $this->entrar('mala', ip: "10.0.1.{$i}")->assertStatus(401);
        }

        $this->entrar('mala', ip: '10.0.9.9')->assertStatus(429)->assertHeader('Retry-After');
        $this->entrar(ip: '10.0.9.10')->assertStatus(429);   // ni la correcta, mientras dura la espera
        Notification::assertSentToTimes($u, IntentosDeAccesoNotification::class, 1);

        $this->travel(61)->seconds();
        $this->entrar('mala', ip: '10.0.9.11')->assertStatus(401);
        $this->entrar(ip: '10.0.9.12')->assertStatus(429);   // la espera crece
        $this->travel(301)->seconds();
        $this->entrar(ip: '10.0.9.13')->assertOk();
        Notification::assertSentToTimes($u, IntentosDeAccesoNotification::class, 1);
    }

    public function test_un_correo_inexistente_se_frena_igual(): void
    {
        for ($i = 1; $i <= BloqueoCuentaService::FALLOS_PERMITIDOS; $i++) {
            $this->entrar('mala', 'nadie@example.com', "10.0.2.{$i}")->assertStatus(401);
        }
        $this->entrar('mala', 'NADIE@example.com', '10.0.2.99')->assertStatus(429);
        Notification::assertNothingSent();
    }

    public function test_recuperar_la_contrasena_responde_igual_exista_o_no_la_cuenta(): void
    {
        $this->usuario();
        $si = $this->postJson('/api/forgot-password', ['correo' => 'ana@example.com'])->assertOk();
        $no = $this->postJson('/api/forgot-password', ['correo' => 'nadie@example.com'])->assertOk();

        $this->assertSame($si->json(), $no->json());
        Mail::assertQueuedCount(1);
        $this->assertSame(
            $this->postJson('/api/forgot-password', ['correo' => 'ana@example.com'])->assertStatus(429)->json('message') !== null,
            $this->postJson('/api/forgot-password', ['correo' => 'nadie@example.com'])->assertStatus(429)->json('message') !== null,
        );
    }
}
