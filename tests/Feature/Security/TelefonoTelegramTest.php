<?php

namespace Tests\Feature\Security;

use App\Models\TelefonoVerificacion;
use App\Models\User;
use App\Support\Telefono;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        return $this->actingAs(($u ?? $this->u)->fresh())->withServerVariables(['REMOTE_ADDR' => "10.30.{$this->ip}.1"])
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

    private function confirmar(string $codigo, ?User $u = null)
    {
        $this->ip++;

        return $this->actingAs(($u ?? $this->u)->fresh())->withServerVariables(['REMOTE_ADDR' => "10.31.{$this->ip}.1"])
            ->postJson('/api/perfil/telefono/confirmar-codigo', ['codigo' => $codigo]);
    }

    private function reenviar()
    {
        $this->ip++;

        return $this->actingAs($this->u->fresh())->withServerVariables(['REMOTE_ADDR' => "10.32.{$this->ip}.1"])
            ->postJson('/api/perfil/telefono/reenviar-codigo');
    }

    private function estado()
    {
        return $this->actingAs($this->u->fresh())->getJson('/api/perfil/telefono/estado');
    }

    /** El último código que el bot escribió en el chat. */
    private function codigo(): string
    {
        foreach (array_reverse($this->enviados()) as $m) {
            if (preg_match('/es: \*(\d{6})\*/', (string) ($m['text'] ?? ''), $c)) {
                return $c[1];
            }
        }
        $this->fail('El bot no ha enviado ningún código.');
    }

    private function otro(string $codigo): string
    {
        return $codigo === '111111' ? '222222' : '111111';
    }

    /** Abre el bot, comparte el contacto y devuelve el código recibido. */
    private function recibirCodigo(string $telefono = '+525512345678'): string
    {
        $this->start($this->iniciar($telefono)->assertCreated()->json());
        $this->compartir($telefono);

        return $this->codigo();
    }

    private function verificar(string $telefono = '+525512345678'): void
    {
        $this->confirmar($this->recibirCodigo($telefono))->assertOk();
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

    public function test_sin_chat_vinculado_iniciar_devuelve_solo_el_enlace_y_no_envia_nada(): void
    {
        $r = $this->iniciar()->assertCreated()->assertJsonPath('modo', 'abrir')->assertJsonPath('expires_in', 600)->assertJsonPath('telefono', '+525512345678')->json();

        $this->assertMatchesRegularExpression('#^https://t\.me/KikiiTickBot\?start=[A-Za-z0-9]{32}$#', $r['deep_link']);
        $token = substr($r['deep_link'], -32);
        $fila = DB::table('telefono_verificaciones')->first();
        $this->assertSame(hash('sha256', $token), $fila->token_hash);
        $this->assertNull($fila->codigo_hash);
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
        return ['corto' => ['12345'], 'letras' => ['55abc45678'], 'sin prefijo' => ['525512345678'], 'cero' => ['+05512345678'], 'México incompleto' => ['+52551234567']];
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
        $this->actingAs($this->u)->getJson('/api/perfil/telefono/estado')->assertJsonPath('pendiente.paso', 'contacto')->assertJsonPath('verificado', false);
    }

    public static function formatosDeTelegram(): array
    {
        return ['con +' => ['+525512345678'], 'sin +' => ['525512345678'], 'móvil antiguo +521' => ['+5215512345678']];
    }

    #[DataProvider('formatosDeTelegram')]
    public function test_el_contacto_propio_que_coincide_envia_el_codigo_sin_verificar_todavia(string $formato): void
    {
        $this->start($this->iniciar()->json());
        $this->compartir($formato);

        $texto = $this->ultimoTexto();
        $this->assertMatchesRegularExpression('/^🔐 Tu código de verificación de KikiiTick para el número \+525512345678 es: \*\d{6}\*\. Válido por 10 minutos\./u', $texto);
        $this->assertNull($this->u->fresh()->telefono_verificado_at, 'falta escribirlo en KikiiTick');
        $this->assertNull($this->u->fresh()->telegram_chat_id);

        $fila = TelefonoVerificacion::first();
        $this->assertTrue(Hash::check($this->codigo(), $fila->codigo_hash));
        $this->assertStringNotContainsString($this->codigo(), (string) json_encode(DB::table('telefono_verificaciones')->first()));
        $this->estado()->assertJsonPath('pendiente.paso', 'codigo')->assertJsonPath('pendiente.codigo_activo', true)->assertJsonPath('pendiente.intentos_restantes', 5);
    }

    public function test_el_codigo_correcto_verifica_guarda_y_avisa_por_telegram(): void
    {
        $codigo = $this->recibirCodigo();

        $respuesta = $this->confirmar($codigo)->assertOk()->assertJsonPath('user.telefono', '+525512345678');

        $this->assertNotNull($respuesta->json('user.telefono_verificado_at'));
        $u = $this->u->fresh();
        $this->assertSame(['+525512345678', (string) self::CHAT, 'anaruiz'], [$u->telefono, $u->telegram_chat_id, $u->telegram_username]);
        $this->assertSame(Telefono::huella('+525512345678'), $u->telefono_hash);
        $this->assertSame(Telefono::huella('+525512345678'), $u->telegram_telefono_hash);
        $this->assertSame('✅ Número verificado en KikiiTick', $this->ultimoTexto());
        $fila = TelefonoVerificacion::first();
        $this->assertNotNull($fila->verified_at);
        $this->assertNull($fila->codigo_hash);
        $this->estado()->assertJsonPath('verificado', true)->assertJsonPath('pendiente', null);
        $this->actingAs($u)->getJson('/api/perfil/seguridad')->assertJsonPath('canal', 'telegram');

        // De un solo uso.
        $this->confirmar($codigo)->assertStatus(422)->assertJsonValidationErrorFor('codigo');
    }

    public function test_un_numero_nuevo_se_aplica_solo_al_confirmar_el_codigo(): void
    {
        $codigo = $this->recibirCodigo('+525599990000');
        $this->assertSame('+525512345678', $this->u->fresh()->telefono);

        $this->confirmar($codigo)->assertOk();

        $this->assertSame('+525599990000', $this->u->fresh()->telefono);
    }

    public function test_un_codigo_equivocado_se_rechaza_y_descuenta_intentos(): void
    {
        $codigo = $this->recibirCodigo();

        $this->confirmar($this->otro($codigo))->assertStatus(422)->assertJsonPath('errors.codigo.0', 'El código no es correcto. Te quedan 4 intentos.');
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
        $this->confirmar($codigo)->assertOk();
    }

    public function test_al_quinto_codigo_equivocado_el_codigo_se_destruye(): void
    {
        $codigo = $this->recibirCodigo();
        for ($i = 0; $i < 4; $i++) {
            $this->confirmar($this->otro($codigo))->assertStatus(422);
        }
        $this->confirmar($this->otro($codigo))->assertStatus(422)->assertJsonPath('errors.codigo.0', 'Demasiados intentos. Ese código ya no sirve: pide uno nuevo.');

        $this->confirmar($codigo)->assertStatus(422);
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
        $this->assertNull(TelefonoVerificacion::first()->codigo_hash);
        $this->estado()->assertJsonPath('pendiente.codigo_activo', false);

        // Con un código nuevo (tras 60 s) vuelve a poderse.
        $this->travel(61)->seconds();
        $this->reenviar()->assertOk();
        $this->confirmar($this->codigo())->assertOk();
    }

    public function test_el_codigo_vence_a_los_10_minutos_y_se_puede_pedir_otro(): void
    {
        $codigo = $this->recibirCodigo();
        $this->travel(10)->minutes();
        $this->travel(1)->seconds();

        $this->confirmar($codigo)->assertStatus(422)->assertJsonPath('errors.codigo.0', 'El código venció o ya no sirve. Pide uno nuevo.');
        $this->reenviar()->assertOk();
        $this->confirmar($this->codigo())->assertOk();
    }

    public function test_reenviar_espera_60_segundos_y_anula_el_codigo_anterior(): void
    {
        $viejo = $this->recibirCodigo();
        $this->reenviar()->assertStatus(429)->assertHeader('Retry-After')->assertJsonStructure(['reenviar_en']);
        $this->travel(61)->seconds();
        $this->reenviar()->assertOk()->assertJsonPath('reenviar_en', 60);
        $nuevo = $this->codigo();

        if ($viejo !== $nuevo) {
            $this->confirmar($viejo)->assertStatus(422);
        }
        $this->confirmar($nuevo)->assertOk();
    }

    public function test_no_se_envian_mas_de_cinco_codigos_por_hora(): void
    {
        $this->recibirCodigo();
        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->reenviar()->assertOk();
        }
        $this->travel(61)->seconds();

        $this->reenviar()->assertStatus(429)->assertHeader('Retry-After', '3600');
        $this->iniciar()->assertStatus(429);

        $this->travel(61)->minutes();
        $this->iniciar()->assertCreated();
    }

    public function test_sin_haber_compartido_el_contacto_no_hay_codigo_que_confirmar_ni_reenviar(): void
    {
        $this->confirmar('123456')->assertStatus(422);
        $this->reenviar()->assertStatus(409);
        $this->start($this->iniciar()->json());

        $this->confirmar('123456')->assertStatus(422)->assertJsonPath('errors.codigo.0', 'Primero abre el bot y comparte tu número para recibir el código.');
        $this->reenviar()->assertStatus(409);
        $this->confirmar('12345')->assertStatus(422);
        $this->confirmar('abcdef')->assertStatus(422);
    }

    public function test_el_codigo_de_una_cuenta_no_sirve_en_otra(): void
    {
        $codigo = $this->recibirCodigo();
        $otra = User::factory()->create(['telefono' => '5500002222']);

        $this->confirmar($codigo, $otra)->assertStatus(422);

        $this->assertNull($otra->fresh()->telefono_verificado_at);
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
    }

    public function test_si_el_bot_no_puede_entregar_el_codigo_no_queda_ninguno(): void
    {
        $this->start($this->iniciar()->json());
        Http::swap(new Factory);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 403)]);

        $this->compartir('+525512345678');

        $this->assertNull(TelefonoVerificacion::first()->codigo_hash);
        $this->travel(1)->seconds();
        $this->reenviar()->assertStatus(503);
    }

    // ───────── Chat ya vinculado ─────────

    public function test_un_numero_ya_demostrado_por_ese_chat_recibe_el_codigo_directo(): void
    {
        $this->verificar();
        // La persona cambia a otro número sin verificarlo y vuelve al anterior.
        $this->ip++;
        $this->actingAs($this->u->fresh())->patchJson('/api/user/perfil', ['nombre' => 'Ana Ruiz', 'telefono' => '5500001111'])->assertOk();
        $this->actingAs($this->u->fresh())->patchJson('/api/user/perfil', ['nombre' => 'Ana Ruiz', 'telefono' => '5512345678'])->assertOk();
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
        $this->travel(61)->seconds();
        $antes = count($this->enviados());

        $this->iniciar()->assertCreated()->assertJsonPath('modo', 'codigo');

        $this->assertCount($antes + 1, $this->enviados());
        $this->assertSame((string) self::CHAT, $this->enviados()[$antes]['chat_id']);
        $this->confirmar($this->codigo())->assertOk();
    }

    public function test_un_numero_distinto_al_demostrado_vuelve_a_pedir_el_contacto(): void
    {
        $this->verificar();
        $this->travel(61)->seconds();

        $this->iniciar('5599990000')->assertCreated()->assertJsonPath('modo', 'contacto');

        $this->assertStringContainsString('Toca el botón', $this->ultimoTexto());
        $this->assertNull(TelefonoVerificacion::first()->codigo_hash);
        $this->compartir('+525512345678');   // el contacto sigue siendo el número anterior
        $this->assertStringContainsString('no coincide', $this->ultimoTexto());
        $this->assertNull(TelefonoVerificacion::first()->codigo_hash);
    }

    public function test_tras_cambiar_de_cuenta_de_telegram_el_chat_nuevo_demuestra_el_numero(): void
    {
        $this->verificar();
        $this->u->forceFill(['telefono_verificado_at' => null])->save();
        $this->travel(61)->seconds();
        $r = $this->iniciar()->assertJsonPath('modo', 'codigo')->json();

        $this->bot(['text' => '/start '.substr($r['deep_link'], -32)], chat: 1000)->assertOk();

        $this->assertStringContainsString('Toca el botón', $this->ultimoTexto());
        $this->assertNull(TelefonoVerificacion::first()->codigo_hash);
        $this->bot(['contact' => ['user_id' => self::YO, 'phone_number' => '+525512345678']], chat: 1000)->assertOk();
        $this->confirmar($this->codigo())->assertOk();
        $this->assertSame('1000', $this->u->fresh()->telegram_chat_id);
    }

    public function test_si_el_chat_vinculado_ya_no_recibe_mensajes_se_vuelve_al_enlace(): void
    {
        $this->verificar();
        $this->u->forceFill(['telefono_verificado_at' => null])->save();
        $this->travel(61)->seconds();
        Http::swap(new Factory);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 403)]);

        $this->iniciar()->assertCreated()->assertJsonPath('modo', 'abrir');

        $this->assertNull(TelefonoVerificacion::first()->chat_id);
    }

    public function test_un_enlace_ya_abierto_no_sirve_en_otra_conversacion(): void
    {
        $r = $this->iniciar()->json();
        $this->start($r);

        $this->bot(['text' => '/start '.substr($r['deep_link'], -32)], chat: 1000)->assertOk();

        $this->assertStringContainsString('otra conversación', $this->ultimoTexto());
        $this->assertSame((string) self::CHAT, TelefonoVerificacion::first()->chat_id);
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
        $this->confirmar($this->codigo())->assertOk();
    }

    public function test_los_mismos_ultimos_10_digitos_de_otro_pais_no_bastan(): void
    {
        $this->start($this->iniciar()->json());
        $this->compartir('+15512345678');

        $this->assertNull(TelefonoVerificacion::first()->codigo_hash);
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
        $this->assertNull(TelefonoVerificacion::first()->codigo_hash);
        $this->assertStringContainsString('ya venció', $this->ultimoTexto());
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
    }

    public function test_si_otra_cuenta_verifico_el_numero_mientras_tanto_no_se_duplica(): void
    {
        $this->start($this->iniciar()->json());
        $otra = User::factory()->create(['telefono' => '5512345678']);
        $otra->forceFill(['telefono_verificado_at' => now()])->save();

        $this->compartir('+525512345678');
        $this->assertStringContainsString('otra cuenta', $this->ultimoTexto());

        $otra->forceFill(['telefono_verificado_at' => null])->save();
        $this->travel(61)->seconds();
        $codigo = $this->recibirCodigo();
        $otra->forceFill(['telefono_verificado_at' => now()])->save();   // se adelanta entre el código y la confirmación

        $this->confirmar($codigo)->assertStatus(422)->assertJsonPath('errors.codigo.0', 'Ese número ya está verificado en otra cuenta.');
        $this->assertNull($this->u->fresh()->telefono_verificado_at);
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
        $this->verificar();

        $this->actingAs($this->u->fresh())->deleteJson('/api/perfil/telefono')->assertOk();

        $u = $this->u->fresh();
        $this->assertSame('+525512345678', $u->telefono);
        $this->assertNull($u->telefono_verificado_at);
        $this->assertNull($u->telegram_chat_id);
        $this->assertNull($u->telegram_username);
        $this->assertNull($u->telegram_telefono_hash);
        $this->assertSame(0, TelefonoVerificacion::count());
    }

    public function test_los_datos_de_telegram_no_se_exponen_al_cliente(): void
    {
        $this->u->forceFill(['telegram_chat_id' => '555'])->save();

        $contenido = $this->actingAs($this->u)->getJson('/api/user')->getContent();

        $this->assertStringNotContainsString('telegram_chat_id', $contenido);
        $this->assertStringNotContainsString('telefono_hash', $contenido);
        $this->assertStringNotContainsString('telegram_telefono_hash', $contenido);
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
