<?php

namespace Tests\Feature\Security;

use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use App\Services\OtpService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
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

    public function test_en_modo_auto_sin_canal_de_entrega_no_se_bloquea_el_cambio(): void
    {
        config(['kikitick.otp' => 'auto', 'mail.default' => 'log']);

        $this->actingAs($this->u)->getJson('/api/perfil/seguridad')->assertJsonPath('otp_exigido', false)->assertJsonPath('canal', null);
        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio)->assertOk();
    }

    public function test_en_modo_auto_con_correo_real_si_se_exige(): void
    {
        config(['kikitick.otp' => 'auto', 'mail.default' => 'smtp']);

        $this->actingAs($this->u)->putJson('/api/user/contrasena', $this->cambio)->assertStatus(422)->assertJsonValidationErrors('codigo');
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
