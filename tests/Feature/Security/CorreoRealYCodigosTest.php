<?php

namespace Tests\Feature\Security;

use App\Listeners\RegistrarEnvioSmtp;
use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use App\Rules\CorreoConDominio;
use App\Services\VerificadorDominioCorreo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Correo con dominio real (registro MX, sin red en las pruebas) y blindaje de los códigos de seguridad de las acciones
 * con sesión. Los de activación y recuperación están en `BrechaCodigosDeCuentaTest`.
 */
class CorreoRealYCodigosTest extends TestCase
{
    use RefreshDatabase;

    /** DNS de mentira: solo `gmail.com` y `empresa.mx` reciben correo. Cuenta las consultas. */
    private function dns(bool $caido = false): VerificadorDominioCorreo
    {
        $falso = new class($caido) extends VerificadorDominioCorreo
        {
            public array $consultas = [];

            public function __construct(private readonly bool $caido) {}

            protected function destinosMx(string $dominio): array
            {
                $this->consultas[] = $dominio;
                if ($this->caido) {
                    return [];
                }

                return ['gmail.com' => ['gmail-smtp-in.l.google.com'], 'empresa.mx' => ['mx.empresa.mx'], 'sincorreo.com' => ['']][$dominio] ?? [];
            }
        };
        $this->app->instance(VerificadorDominioCorreo::class, $falso);
        config(['kikitick.verificar_mx' => true]);

        return $falso;
    }

    private function registro(string $correo)
    {
        return $this->postJson('/api/registro', [
            'nombre' => 'Persona Nueva', 'correo' => $correo, 'contrasena' => 'Segura#2026x',
            'contrasena_confirmation' => 'Segura#2026x', 'acepta_terminos' => true,
        ]);
    }

    // ───────── Dominio ─────────

    public function test_en_las_pruebas_no_se_consulta_el_dns(): void
    {
        $this->assertFalse(config('kikitick.verificar_mx'));
        $this->assertTrue(Validator::make(['c' => 'a@dominioquenoexiste999.com'], ['c' => [new CorreoConDominio]])->passes());
    }

    public function test_un_dominio_inexistente_o_sin_correo_se_rechaza_antes_de_enviar_nada(): void
    {
        Mail::fake();
        $this->dns();

        foreach (['prueba@dominioquenoexiste999.com', 'prueba@sincorreo.com'] as $correo) {
            $r = $this->registro($correo)->assertStatus(422)->assertJsonValidationErrorFor('correo');
            $this->assertStringContainsString('no existe o no recibe correo', $r->json('errors.correo.0'));
        }
        $this->postJson('/api/enviar-codigo', ['correo' => 'x@dominioquenoexiste999.com'])->assertStatus(422);
        $this->postJson('/api/forgot-password', ['correo' => 'x@dominioquenoexiste999.com'])->assertStatus(422);

        $this->assertSame(0, User::count());
        Mail::assertNothingOutgoing();
    }

    public function test_un_dominio_con_mx_pasa_y_el_resultado_se_recuerda(): void
    {
        Mail::fake();
        $dns = $this->dns();

        $this->registro('real+alias@gmail.com')->assertCreated();
        $this->assertTrue($dns->recibeCorreo('otra@GMAIL.com'));
        $this->assertSame(['gmail.com'], $dns->consultas);
    }

    public function test_si_el_dns_no_responde_no_se_rechaza_a_nadie_ni_se_recuerda_el_fallo(): void
    {
        $dns = $this->dns(caido: true);

        $this->assertTrue($dns->recibeCorreo('a@empresa.mx'));
        $this->assertNull(Cache::get('mx:empresa.mx'));
    }

    public function test_la_validacion_se_aplica_a_facturacion_y_taquilla(): void
    {
        $this->dns();
        $cliente = User::factory()->create();
        $this->actingAs($cliente)->putJson('/api/perfil/datos-fiscales', [
            'rfc' => 'XAXX010101000', 'razon_social' => 'Alguien', 'correo_facturacion' => 'f@dominioquenoexiste999.com',
        ])->assertStatus(422)->assertJsonValidationErrorFor('correo_facturacion');

        $this->actingAs(User::factory()->admin()->create())->postJson('/api/boletos/comprar-pos', [
            'evento_id' => 1, 'asiento_ids' => [1], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@dominioquenoexiste999.com',
        ])->assertStatus(422)->assertJsonValidationErrorFor('cliente_email');
    }

    // ───────── Códigos con sesión (contraseña y expediente) ─────────

    public function test_el_codigo_de_contrasena_y_expediente_se_guarda_con_hash_y_muere_al_quinto_fallo(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'kikitick.otp' => 'obligatorio']);
        $u = User::factory()->create(['contrasena' => 'Actual#2026x']);
        $cambio = ['contrasena_actual' => 'Actual#2026x', 'contrasena' => 'Nueva#2026xyz', 'contrasena_confirmation' => 'Nueva#2026xyz'];

        foreach (['contrasena', 'expediente'] as $proposito) {
            $r = $this->actingAs($u)->postJson('/api/perfil/codigo', ['proposito' => $proposito])->assertOk();
            $codigo = Mail::queued(CodigoVerificacionMail::class)->last()->codigo;
            $guardado = Cache::get("otp:{$proposito}:{$u->id}");

            $this->assertNotSame($codigo, $guardado['hash']);
            $this->assertTrue(Hash::check($codigo, $guardado['hash']));
            $this->assertStringNotContainsString($codigo, $r->getContent());
            $this->actingAs($u)->postJson('/api/perfil/codigo', ['proposito' => $proposito])->assertStatus(429);
        }

        $bueno = Mail::queued(CodigoVerificacionMail::class)->first()->codigo;
        $malo = $bueno === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->travel(61)->seconds();   // el límite por minuto de la ruta no es lo que se prueba
            $this->actingAs($u)->putJson('/api/user/contrasena', $cambio + ['codigo' => $malo])->assertStatus(422);
        }
        $this->assertNull(Cache::get("otp:contrasena:{$u->id}"));
        $this->travel(61)->seconds();
        $this->actingAs($u)->putJson('/api/user/contrasena', $cambio + ['codigo' => $bueno])->assertStatus(422);
        $this->assertTrue(Hash::check('Actual#2026x', $u->fresh()->contrasena));
    }

    public function test_el_codigo_de_seguridad_vence_a_los_10_minutos(): void
    {
        config(['kikitick.otp' => 'obligatorio']);
        $u = User::factory()->create(['contrasena' => 'Actual#2026x']);
        $codigo = $this->codigoVigente($u);
        $this->travel(11)->minutes();

        $this->actingAs($u)->putJson('/api/user/contrasena', [
            'contrasena_actual' => 'Actual#2026x', 'contrasena' => 'Nueva#2026xyz', 'contrasena_confirmation' => 'Nueva#2026xyz', 'codigo' => $codigo,
        ])->assertStatus(422)->assertJsonValidationErrorFor('codigo');
    }

    // ───────── Registro del envío SMTP ─────────

    public function test_el_registro_del_envio_esta_conectado_una_sola_vez(): void
    {
        // Laravel descubre solo los listeners de app/Listeners: registrarlo a mano duplicaba cada línea del log.
        $this->assertCount(1, app('events')->getListeners(MessageSent::class));
    }

    public function test_del_dialogo_smtp_solo_se_registra_la_linea_de_aceptacion(): void
    {
        $dialogo = "[t] > AUTH LOGIN\r\n[t] < 235 2.7.0 Accepted\r\n[t] > RCPT TO:<x@gmail.com>\r\n[t] < 250 2.1.5 OK abc - gsmtp\r\n[t] > .\r\n[t] < 250 2.0.0 OK  1700000000 abc - gsmtp\r\n[t] > QUIT\r\n";

        $this->assertSame('250 2.0.0 OK  1700000000 abc - gsmtp', RegistrarEnvioSmtp::respuestaDeAceptacion($dialogo));
        $this->assertNull(RegistrarEnvioSmtp::respuestaDeAceptacion('[t] < 535 5.7.8 Username and Password not accepted'));
    }
}
