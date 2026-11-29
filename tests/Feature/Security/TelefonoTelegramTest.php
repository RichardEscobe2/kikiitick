<?php

namespace Tests\Feature\Security;

use App\Models\TelefonoVerificacion;
use App\Models\User;
use App\Support\Telefono;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Verificación del teléfono con KikiiTickBot. Telegram siempre es un doble (`Http::fake`): no se usa la red. */
class TelefonoTelegramTest extends TestCase
{
    use RefreshDatabase;

    private const CHAT = 999;

    private const YO = 42;

    private User $u;

    private int $ip = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => 'token-de-prueba', 'services.telegram.bot_username' => 'KikiiTickBot', 'services.telegram.webhook_secret' => 'secreto-de-prueba']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->u = User::factory()->create(['correo' => 'ana.ruiz@gmail.com', 'telefono' => '5512345678']);
    }

    private function iniciar(?string $telefono = null, ?User $u = null)
    {
        $this->ip++;

        return $this->actingAs($u ?? $this->u)->withServerVariables(['REMOTE_ADDR' => "10.30.{$this->ip}.1"])
            ->postJson('/api/perfil/telefono/iniciar-verificacion', $telefono === null ? [] : ['telefono' => $telefono]);
    }

    private function bot(array $mensaje, ?string $secreto = 'secreto-de-prueba', int $chat = self::CHAT)
    {
        $cabeceras = $secreto === null ? [] : ['X-Telegram-Bot-Api-Secret-Token' => $secreto];

        return $this->postJson('/api/telegram/webhook', ['update_id' => 1, 'message' => $mensaje + [
            'chat' => ['id' => $chat, 'type' => 'private'], 'from' => ['id' => self::YO, 'username' => 'anaruiz'],
        ]], $cabeceras);
    }

    private function start(array $solicitud): void
    {
        $this->bot(['text' => '/start '.substr($solicitud['deep_link'], strpos($solicitud['deep_link'], '=') + 1)])->assertOk();
    }

    private function compartir(string $numero, int $usuarioDelContacto = self::YO): void
    {
        $this->bot(['contact' => ['user_id' => $usuarioDelContacto, 'phone_number' => $numero]])->assertOk();
    }

    /** @return list<array<string,mixed>> */
    private function enviados(): array
    {
        return Http::recorded()->map(fn ($par) => $par[0]->data())->values()->all();
    }

    private function ultimoTexto(): string
    {
        $m = $this->enviados();

        return (string) end($m)['text'];
    }

    // ───────── Inicio desde el perfil ─────────

    public function test_iniciar_devuelve_el_enlace_y_el_codigo_sin_guardarlos_en_claro(): void
    {
        $r = $this->iniciar()->assertCreated()->assertJsonPath('expires_in', 600)->assertJsonPath('telefono', '+525512345678')->json();

        $this->assertMatchesRegularExpression('#^https://t\.me/KikiiTickBot\?start=[A-Za-z0-9]{32}$#', $r['deep_link']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $r['codigo_manual']);
        $token = substr($r['deep_link'], -32);
        $fila = DB::table('telefono_verificaciones')->first();
        $this->assertSame(hash('sha256', $token), $fila->token_hash);
        $this->assertNotSame($r['codigo_manual'], $fila->codigo_otp_hash);
        $this->assertSame(64, strlen($fila->codigo_otp_hash));
        foreach ((array) $fila as $valor) {
            $this->assertStringNotContainsString($token, (string) $valor);
            $this->assertStringNotContainsString('5512345678', (string) $valor);
        }
        Http::assertNothingSent();
    }

    public function test_el_reenvio_espera_60_segundos_y_anula_el_enlace_anterior(): void
    {
        $viejo = $this->iniciar()->assertCreated()->json();
        $this->iniciar()->assertStatus(429)->assertHeader('Retry-After')->assertJsonStructure(['reenviar_en']);
        $this->travel(61)->seconds();
        $this->iniciar()->assertCreated();

        $this->assertSame(1, TelefonoVerificacion::count());
        $this->start($viejo);
        $this->assertStringContainsString('venció o no existe', $this->ultimoTexto());
    }

    public static function numerosInvalidos(): array
    {
        return ['corto' => ['12345'], 'letras' => ['55abc45678'], 'sin prefijo' => ['525512345678'], 'cero' => ['+05512345678']];
    }

    #[DataProvider('numerosInvalidos')]
    public function test_un_numero_mal_escrito_se_rechaza_y_no_consume_la_espera(string $numero): void
    {
        $this->iniciar($numero)->assertStatus(422)->assertJsonValidationErrorFor('telefono');
        $this->iniciar('+525512345678')->assertCreated();
    }

    public function test_un_numero_verificado_en_otra_cuenta_activa_no_se_puede_usar(): void
    {
        $otra = User::factory()->create(['telefono' => '5588887777']);
        $otra->forceFill(['telefono_verificado_at' => now()])->save();

        $this->iniciar('5588887777')->assertStatus(422)->assertJsonPath('errors.telefono.0', 'Ese número ya está verificado en otra cuenta.');

        $otra->delete();   // una cuenta eliminada no lo retiene
        $this->travel(61)->seconds();
        $this->iniciar('5588887777')->assertCreated();
    }

    public function test_sin_sesion_o_sin_bot_no_se_puede_iniciar(): void
    {
        $this->postJson('/api/perfil/telefono/iniciar-verificacion')->assertUnauthorized();
        config(['services.telegram.bot_token' => '']);
        $this->iniciar()->assertStatus(503);
    }

    // ───────── Webhook ─────────

    public function test_el_webhook_exige_la_cabecera_secreta(): void
    {
        $r = $this->iniciar()->json();
        $texto = ['text' => '/start '.substr($r['deep_link'], -32)];

        $this->bot($texto, null)->assertUnauthorized();
        $this->bot($texto, 'otro-secreto')->assertUnauthorized();
        config(['services.telegram.webhook_secret' => '']);
        $this->bot($texto, '')->assertUnauthorized();

        Http::assertNothingSent();
        $this->assertNull(TelefonoVerificacion::first()->chat_id);
    }

    public function test_start_pide_el_contacto_con_el_boton_nativo_y_dice_de_que_cuenta_es(): void
    {
        $this->start($this->iniciar()->json());

        $m = $this->enviados()[0];
        $this->assertSame((string) self::CHAT, $m['chat_id']);
        $this->assertStringContainsString('Toca el botón de abajo para confirmar tu número de teléfono en KikiiTick', $m['text']);
        $this->assertStringContainsString('ana•••@gmail.com', $m['text']);
        $this->assertTrue($m['reply_markup']['keyboard'][0][0]['request_contact']);
        $this->assertTrue($m['reply_markup']['one_time_keyboard']);
        $this->actingAs($this->u)->getJson('/api/perfil/telefono/estado')->assertJsonPath('pendiente.bot_abierto', true)->assertJsonPath('verificado', false);
    }

    public static function formatosDeTelegram(): array
    {
        return ['con +' => ['+525512345678'], 'sin +' => ['525512345678'], 'móvil antiguo +521' => ['+5215512345678']];
    }

    #[DataProvider('formatosDeTelegram')]
    public function test_el_contacto_propio_que_coincide_verifica_el_telefono(string $formato): void
    {
        $r = $this->iniciar()->json();
        $this->start($r);
        $this->compartir($formato);

        $u = $this->u->fresh();
        $this->assertNotNull($u->telefono_verificado_at);
        $this->assertSame(['+525512345678', (string) self::CHAT, 'anaruiz'], [$u->telefono, $u->telegram_chat_id, $u->telegram_username]);
        $this->assertSame(Telefono::huella('+525512345678'), $u->telefono_hash);
        $this->assertSame('✅ Tu teléfono quedó verificado en KikiiTick.', $this->ultimoTexto());
        $this->assertNotNull(TelefonoVerificacion::first()->verified_at);
        $this->actingAs($u)->getJson('/api/perfil/telefono/estado')->assertJsonPath('verificado', true)->assertJsonPath('pendiente', null);
        $this->actingAs($u)->getJson('/api/perfil/seguridad')->assertJsonPath('canal', 'telegram');

        // El enlace ya se usó.
        $this->start($r);
        $this->assertStringContainsString('venció o no existe', $this->ultimoTexto());
    }

    public function test_un_numero_nuevo_se_aplica_solo_al_verificarlo(): void
    {
        $this->start($this->iniciar('5599990000')->json());
        $this->assertSame('+525512345678', $this->u->fresh()->telefono);

        $this->compartir('+525599990000');

        $this->assertSame('+525599990000', $this->u->fresh()->telefono);
    }

    public function test_el_contacto_de_otra_persona_no_sirve(): void
    {
        $this->start($this->iniciar()->json());

        $this->compartir('+525512345678', usuarioDelContacto: 7);
        $this->assertStringContainsString('no es el tuyo', $this->ultimoTexto());
        $this->bot(['contact' => ['phone_number' => '+525512345678']])->assertOk();   // contacto de la agenda, sin cuenta
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
    }

    public function test_un_numero_distinto_se_avisa_enmascarado_y_permite_reintentar(): void
    {
        $this->start($this->iniciar()->json());
        $this->compartir('+525500001111');

        $texto = $this->ultimoTexto();
        $this->assertStringContainsString('+52 ••• ••• 5678', $texto);
        $this->assertStringNotContainsString('5512345678', $texto);
        $this->assertStringContainsString('/perfil/datos', $texto);
        $this->assertStringContainsString('Te quedan 4 intentos', $texto);
        $this->assertNull($this->u->fresh()->telefono_verificado_at);

        $this->compartir('+525512345678');
        $this->assertNotNull($this->u->fresh()->telefono_verificado_at);
    }

    public function test_los_mismos_ultimos_10_digitos_de_otro_pais_no_bastan(): void
    {
        $this->start($this->iniciar()->json());
        $this->compartir('+15512345678');

        $this->assertNull($this->u->fresh()->telefono_verificado_at);
    }

    public function test_al_quinto_contacto_equivocado_la_solicitud_muere(): void
    {
        $this->start($this->iniciar()->json());
        for ($i = 0; $i < 5; $i++) {
            $this->compartir('+525500001111');
        }
        $this->assertStringContainsString('Se agotaron los intentos', $this->ultimoTexto());

        $this->compartir('+525512345678');
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
        $this->actingAs($this->u)->getJson('/api/perfil/telefono/estado')->assertJsonPath('pendiente', null);
    }

    public function test_el_enlace_vence_a_los_10_minutos_antes_o_despues_de_abrirlo(): void
    {
        $r = $this->iniciar()->json();
        $this->travel(11)->minutes();
        $this->start($r);
        $this->assertStringContainsString('venció o no existe', $this->ultimoTexto());

        $r = $this->iniciar()->json();
        $this->start($r);
        $this->travel(11)->minutes();
        $this->compartir('+525512345678');
        $this->assertStringContainsString('ya venció', $this->ultimoTexto());
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
    }

    public function test_el_codigo_manual_equivale_al_enlace_pero_sigue_exigiendo_el_contacto(): void
    {
        $r = $this->iniciar()->json();

        $this->bot(['text' => "/verificar {$r['codigo_manual']}"])->assertOk();
        $this->assertNull($this->u->fresh()->telefono_verificado_at, 'el código solo no verifica');
        $this->compartir('+525512345678');

        $this->assertNotNull($this->u->fresh()->telefono_verificado_at);
    }

    public function test_adivinar_codigos_se_frena_por_conversacion(): void
    {
        $r = $this->iniciar()->json();
        $malo = $r['codigo_manual'] === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->bot(['text' => "/verificar {$malo}"])->assertOk();
        }

        $this->bot(['text' => "/verificar {$r['codigo_manual']}"])->assertOk();

        $this->assertStringContainsString('Demasiados intentos', $this->ultimoTexto());
        $this->assertNull(TelefonoVerificacion::first()->chat_id);
    }

    public function test_si_otra_cuenta_verifico_el_numero_mientras_tanto_no_se_duplica(): void
    {
        $this->start($this->iniciar()->json());
        User::factory()->create(['telefono' => '5512345678'])->forceFill(['telefono_verificado_at' => now()])->save();

        $this->compartir('+525512345678');

        $this->assertNull($this->u->fresh()->telefono_verificado_at);
        $this->assertStringContainsString('otra cuenta', $this->ultimoTexto());
    }

    public function test_ignora_grupos_y_responde_200_aunque_telegram_falle(): void
    {
        $r = $this->iniciar()->json();
        $this->postJson('/api/telegram/webhook', ['message' => ['text' => '/start '.substr($r['deep_link'], -32), 'chat' => ['id' => -5, 'type' => 'group']]], ['X-Telegram-Bot-Api-Secret-Token' => 'secreto-de-prueba'])->assertOk();
        Http::assertNothingSent();

        Http::fake(['api.telegram.org/*' => fn () => throw new \RuntimeException('sin red')]);
        $this->bot(['text' => 'hola'])->assertOk();
        $this->bot(['text' => 'hola'])->assertOk();
    }

    // ───────── Desvincular ─────────

    public function test_desvincular_quita_la_verificacion_y_conserva_el_numero(): void
    {
        $this->start($this->iniciar()->json());
        $this->compartir('+525512345678');

        $this->actingAs($this->u->fresh())->deleteJson('/api/perfil/telefono')->assertOk();

        $u = $this->u->fresh();
        $this->assertSame('+525512345678', $u->telefono);
        $this->assertNull($u->telefono_verificado_at);
        $this->assertNull($u->telegram_chat_id);
        $this->assertNull($u->telegram_username);
        $this->assertSame(0, TelefonoVerificacion::count());
    }

    public function test_los_datos_de_telegram_no_se_exponen_al_cliente(): void
    {
        $this->u->forceFill(['telegram_chat_id' => '555'])->save();

        $contenido = $this->actingAs($this->u)->getJson('/api/user')->getContent();

        $this->assertStringNotContainsString('telegram_chat_id', $contenido);
        $this->assertStringNotContainsString('telefono_hash', $contenido);
    }

    // ───────── Registro del webhook ─────────

    public function test_el_comando_registra_el_webhook_con_el_secreto_solo_si_el_bot_coincide(): void
    {
        config(['app.url' => 'https://kikiitick.example.com']);
        Http::swap(new Factory);
        Http::fake([
            '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'KikiiTickBot']]),
            '*/setWebhook' => Http::response(['ok' => true]),
            '*/getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => 'https://kikiitick.example.com/api/telegram/webhook']]),
        ]);

        $this->artisan('kikiitick:telegram-webhook')->expectsOutputToContain('último error: (ninguno)')->assertExitCode(0);
        Http::assertSent(fn ($p) => str_ends_with($p->url(), '/setWebhook') && $p['secret_token'] === 'secreto-de-prueba'
            && $p['url'] === 'https://kikiitick.example.com/api/telegram/webhook');

        config(['services.telegram.bot_username' => 'OtroBot']);
        $this->artisan('kikiitick:telegram-webhook')->assertExitCode(1);
    }
}
