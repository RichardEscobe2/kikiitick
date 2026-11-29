<?php

namespace Tests\Feature\Security;

use App\Exceptions\CodigoSeguridadException;
use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use App\Services\OtpService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Segundo factor para cambiar la contraseña y verificación del teléfono con el bot de Telegram. */
class CodigosYTelefonoTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private array $cambio = ['contrasena_actual' => 'Actual#2026x', 'contrasena' => 'Nueva#2026xyz', 'contrasena_confirmation' => 'Nueva#2026xyz'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->u = User::factory()->create(['contrasena' => Hash::make('Actual#2026x'), 'telefono' => '5512345678']);
    }

    public function test_con_codigo_obligatorio_se_exige_y_sirve_una_sola_vez(): void
    {
        config(['kikitick.otp' => 'obligatorio']);
        Mail::fake();

        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio)->assertStatus(422)->assertJsonValidationErrors('codigo');
        $this->actingAs($this->u)->postJson('/api/perfil/codigo', ['proposito' => 'contrasena'])->assertOk()->assertJsonPath('canal', 'correo');
        $codigo = null;
        Mail::assertSent(CodigoVerificacionMail::class, function ($m) use (&$codigo) {
            $codigo = $m->codigo;

            return $m->hasTo($this->u->correo);
        });
        $malo = $codigo === '000000' ? '111111' : '000000';
        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio + ['codigo' => $malo])->assertStatus(422);
        $this->assertTrue(Hash::check('Actual#2026x', $this->u->fresh()->contrasena));

        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio + ['codigo' => $codigo])->assertOk();
        $this->assertTrue(Hash::check('Nueva#2026xyz', $this->u->fresh()->contrasena));
    }

    public function test_cinco_intentos_fallidos_anulan_el_codigo(): void
    {
        config(['kikitick.otp' => 'obligatorio', 'kikitick.checkout_throttle_por_minuto' => 100]);
        Mail::fake();
        $this->actingAs($this->u)->postJson('/api/perfil/codigo', ['proposito' => 'contrasena'])->assertOk();
        $codigo = Mail::sent(CodigoVerificacionMail::class)->first()->codigo;
        $malo = $codigo === '000000' ? '111111' : '000000';
        $servicio = app(OtpService::class);
        for ($i = 0; $i < 5; $i++) {
            try {
                $servicio->exigir($this->u, 'contrasena', $malo);
            } catch (ValidationException) {
            }
        }

        $this->expectException(ValidationException::class);
        $servicio->exigir($this->u, 'contrasena', $codigo);
    }

    public static function modosOtp(): array
    {
        return ['auto' => ['auto'], 'desactivado' => ['desactivado'], 'obligatorio' => ['obligatorio']];
    }

    #[DataProvider('modosOtp')]
    public function test_cambiar_la_contrasena_exige_codigo_en_cualquier_modo(string $modo): void
    {
        config(['kikitick.otp' => $modo, 'mail.default' => 'log']);

        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio)->assertStatus(422)->assertJsonValidationErrors('codigo');
        $this->assertTrue(Hash::check('Actual#2026x', $this->u->fresh()->contrasena));
    }

    public function test_el_codigo_llega_por_correo_y_nunca_en_la_respuesta(): void
    {
        Mail::fake();

        $r = $this->actingAs($this->u)->postJson('/api/perfil/codigo', ['proposito' => 'contrasena'])->assertOk()
            ->assertJsonPath('canales', ['correo'])->assertJsonPath('reenviar_en', 60)->assertJsonPath('expira_en', 600);

        $correo = Mail::sent(CodigoVerificacionMail::class)->first();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $correo->codigo);
        $this->assertTrue($correo->hasTo($this->u->correo));
        $this->assertSame('contrasena', $correo->proposito);
        $correo->assertSeeInHtml($correo->codigo);
        $this->assertStringNotContainsString($correo->codigo, $r->getContent());
        $guardado = Cache::get("otp:contrasena:{$this->u->id}");
        $this->assertNotSame($correo->codigo, $guardado['hash']);
        $this->assertTrue(Hash::check($correo->codigo, $guardado['hash']));
    }

    public function test_el_codigo_vence_a_los_diez_minutos(): void
    {
        $codigo = $this->codigoVigente($this->u);
        $this->travel(11)->minutes();

        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio + ['codigo' => $codigo])
            ->assertStatus(422)->assertJsonValidationErrors('codigo');
        $this->assertTrue(Hash::check('Actual#2026x', $this->u->fresh()->contrasena));
    }

    public function test_el_reenvio_espera_sesenta_segundos_y_anula_el_codigo_anterior(): void
    {
        Mail::fake();
        $pedir = fn () => $this->actingAs($this->u)->postJson('/api/perfil/codigo', ['proposito' => 'contrasena']);

        $pedir()->assertOk();
        $pedir()->assertStatus(429)->assertJsonPath('codigo', 'otp_en_espera')->assertHeader('Retry-After');
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();
        $pedir()->assertOk();
        Mail::assertSentCount(2);
        [$viejo, $nuevo] = Mail::sent(CodigoVerificacionMail::class)->pluck('codigo')->all();
        if ($viejo !== $nuevo) {
            $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio + ['codigo' => $viejo])->assertStatus(422);
        }
        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio + ['codigo' => $nuevo])->assertOk();
    }

    public function test_el_codigo_de_otra_persona_o_de_otra_accion_no_sirve(): void
    {
        $this->codigoVigente(User::factory()->create(), '111222');
        $this->codigoVigente($this->u, '333444', 'expediente');

        foreach (['111222', '333444'] as $codigo) {
            $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio + ['codigo' => $codigo])->assertStatus(422);
        }
        $this->assertTrue(Hash::check('Actual#2026x', $this->u->fresh()->contrasena));
    }

    public function test_en_produccion_sin_correo_real_no_se_envia_ni_se_registra_el_codigo(): void
    {
        config(['mail.default' => 'log', 'services.telegram.bot_token' => '']);
        $this->app['env'] = 'production';
        Mail::fake();

        $this->assertFalse(app(OtpService::class)->puedeEntregar($this->u));
        try {
            app(OtpService::class)->enviar($this->u, 'contrasena');
            $this->fail('debía rechazar el envío');
        } catch (CodigoSeguridadException $e) {
            $this->assertSame([503, 'otp_sin_canal'], [$e->status, $e->codigo]);
        }
        Mail::assertNothingSent();
        $this->assertNull(Cache::get("otp:contrasena:{$this->u->id}"));
    }

    public function test_si_el_servidor_de_correo_falla_se_avisa_y_se_puede_reintentar(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp caído'));

        $this->actingAs($this->u)->postJson('/api/perfil/codigo', ['proposito' => 'contrasena'])
            ->assertStatus(503)->assertJsonPath('codigo', 'otp_no_enviado');
        $this->assertNull(Cache::get("otp:contrasena:{$this->u->id}"));
        $this->assertNull(Cache::get("otp:contrasena:{$this->u->id}:espera"));
    }

    public function test_con_telegram_verificado_sale_por_los_dos_canales(): void
    {
        $this->conBot();
        Mail::fake();
        $this->u->forceFill(['telegram_chat_id' => '999'])->save();

        $this->actingAs($this->u)->postJson('/api/perfil/codigo', ['proposito' => 'contrasena'])->assertOk()->assertJsonPath('canales', ['correo', 'telegram']);

        $codigo = Mail::sent(CodigoVerificacionMail::class)->first()->codigo;
        Http::assertSent(fn ($p) => str_contains($p['text'], $codigo));
    }

    public function test_el_expediente_en_modo_auto_sin_canal_sigue_sin_pedir_codigo(): void
    {
        config(['kikitick.otp' => 'auto', 'mail.default' => 'log']);

        $this->actingAs($this->u)->getJson('/api/perfil/seguridad')
            ->assertJsonPath('otp_exigido', false)->assertJsonPath('canal', null)->assertJsonPath('contrasena_disponible', true);
    }

    private function conBot(): void
    {
        config(['services.telegram.bot_token' => 'token-de-prueba', 'services.telegram.bot_username' => 'KikiiTickBot', 'services.telegram.webhook_secret' => 'secreto']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    private function bot(array $mensaje, string $secreto = 'secreto')
    {
        return $this->postJson('/api/telegram/webhook', ['message' => $mensaje + ['chat' => ['id' => 999, 'type' => 'private'], 'from' => ['id' => 42]]], ['X-Telegram-Bot-Api-Secret-Token' => $secreto]);
    }

    public function test_el_telefono_se_verifica_solo_con_el_contacto_propio_que_coincide(): void
    {
        $this->conBot();
        $enlace = $this->actingAs($this->u)->postJson('/api/perfil/telegram/vincular')->assertOk()->json('enlace');
        $token = substr($enlace, strpos($enlace, '=') + 1);
        $this->bot(['text' => "/start {$token}"], 'otro')->assertStatus(401);
        $this->bot(['text' => "/start {$token}"])->assertOk();

        $codigoEnviado = fn () => collect(Http::recorded())->map(fn ($p) => $p[0]['text'])->map(fn ($t) => preg_match('/código de KikiiTick es (\d{6})/u', $t, $m) ? $m[1] : null)->filter()->last();
        $this->bot(['contact' => ['user_id' => 7, 'phone_number' => '+525512345678']])->assertOk();    // contacto de otra persona
        $this->bot(['contact' => ['user_id' => 42, 'phone_number' => '+525500000000']])->assertOk();   // otro número
        $this->assertNull($codigoEnviado());

        $this->bot(['contact' => ['user_id' => 42, 'phone_number' => '+525512345678']])->assertOk();
        $this->actingAs($this->u)->postJson('/api/perfil/telegram/confirmar', ['codigo' => $codigoEnviado()])->assertOk();
        $this->assertNotNull($this->u->fresh()->telefono_verificado_at);
        $this->assertSame('999', $this->u->fresh()->telegram_chat_id);
        $this->actingAs($this->u->fresh())->getJson('/api/perfil/seguridad')->assertJsonPath('canal', 'telegram');
    }

    public function test_cambiar_el_telefono_quita_la_verificacion(): void
    {
        $this->u->forceFill(['telefono_verificado_at' => now(), 'telegram_chat_id' => '999'])->save();

        $this->actingAs($this->u)->patchJson('/api/user/perfil', ['nombre' => 'Ana Ruiz', 'telefono' => '5599999999'])->assertOk();

        $this->assertNull($this->u->fresh()->telefono_verificado_at);
        $this->assertNull($this->u->fresh()->telegram_chat_id);
    }

    public function test_sin_bot_en_produccion_no_hay_modo_simulado(): void
    {
        config(['services.telegram.bot_token' => '', 'services.telegram.bot_username' => '']);
        $this->app['env'] = 'production';

        $this->assertFalse(app(TelegramService::class)->simulado(), 'en producción el código nunca se escribe en el log');
    }
}
