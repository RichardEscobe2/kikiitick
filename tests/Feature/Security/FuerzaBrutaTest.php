<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** OWASP A07 (API4) · fuerza bruta y abuso: login, OTP, correos, checkout y escaneo de QR responden 429 al exceder su límite. */
class FuerzaBrutaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('x');
    }

    private function repetir(int $veces, callable $peticion): array
    {
        $estatus = [];
        for ($i = 0; $i < $veces; $i++) {
            $estatus[] = $peticion($i)->status();
        }

        return $estatus;
    }

    public function test_el_login_se_bloquea_con_429_tras_demasiados_intentos(): void
    {
        // Un correo distinto cada vez: aquí se mide el límite por IP (el freno por cuenta tiene su propia prueba).
        $e = $this->repetir(11, fn (int $i) => $this->postJson('/api/login', ['correo' => "victima{$i}@gmail.com", 'contrasena' => 'incorrecta']));
        $this->assertSame(429, end($e), 'el 11.º intento fallido recibe 429 (límite de 10/min fuera de producción)');
        $this->assertNotContains(429, array_slice($e, 0, 10));
    }

    public function test_el_limite_de_login_de_produccion_es_5_por_minuto(): void
    {
        $this->assertSame(10, (int) config('kikitick.auth_throttle_por_minuto'), 'fuera de producción el valor por defecto es 10; en producción es 5 (AUTH_THROTTLE_POR_MINUTO)');
        config(['kikitick.auth_throttle_por_minuto' => 5]);
        $e = $this->repetir(6, fn () => $this->postJson('/api/login', ['correo' => 'victima@gmail.com', 'contrasena' => 'x']));
        $this->assertSame(429, end($e));
        $this->assertNotContains(429, array_slice($e, 0, 5));
    }

    public function test_el_contador_es_por_ip_y_por_ip_mas_correo(): void
    {
        config(['kikitick.auth_throttle_por_minuto' => 3]);
        // Otra IP no hereda el bloqueo de la primera.
        $this->repetir(4, fn () => $this->postJson('/api/login', ['correo' => 'objetivo@gmail.com', 'contrasena' => 'x']));
        $this->assertSame(429, $this->postJson('/api/login', ['correo' => 'objetivo@gmail.com', 'contrasena' => 'x'])->status());
        $otra = $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->postJson('/api/login', ['correo' => 'objetivo@gmail.com', 'contrasena' => 'x'])->status();
        $this->assertNotSame(429, $otra);
    }

    public function test_la_verificacion_otp_se_bloquea_tras_5_intentos_por_correo(): void
    {
        $e = $this->repetir(6, fn () => $this->postJson('/api/verificar-codigo', ['correo' => 'otp@gmail.com', 'codigo' => '000000']));
        $this->assertSame(429, end($e));
        $this->assertNotContains(429, array_slice($e, 0, 5));
    }

    public function test_el_envio_de_codigos_y_la_recuperacion_de_contrasena_no_permiten_spam_de_correos(): void
    {
        $e = $this->repetir(4, fn () => $this->postJson('/api/forgot-password', ['correo' => 'tercero@gmail.com']));
        $this->assertSame(429, end($e));
        $e = $this->repetir(4, fn () => $this->postJson('/api/enviar-codigo', ['correo' => 'otro@gmail.com']));
        $this->assertSame(429, end($e));
    }

    public function test_reservar_y_comprar_tienen_limite_por_usuario(): void
    {
        config(['kikitick.checkout_throttle_por_minuto' => 3]);
        $u = User::factory()->create();
        $e = $this->repetir(4, fn () => $this->actingAs($u)->postJson('/api/boletos/reservar', ['evento_id' => 999999, 'asiento_ids' => [1]]));
        $this->assertSame(429, end($e));
        $e = $this->repetir(4, fn () => $this->actingAs(User::factory()->create())->postJson('/api/boletos/comprar', ['evento_id' => 999999, 'asiento_ids' => [1], 'metodo_pago' => 'tarjeta']));
        $this->assertNotContains(429, $e, 'el contador es por usuario: otro usuario no hereda el bloqueo');
    }

    public function test_el_escaneo_de_qr_se_frena_con_429_por_usuario_del_escaner(): void
    {
        config(['kikitick.acceso_throttle_por_minuto' => 5]);
        $puerta = User::factory()->acceso()->create();
        $e = $this->repetir(6, fn ($i) => $this->actingAs($puerta)->postJson('/api/accesos/validar', ['codigo' => "adivinando-{$i}"]));
        $this->assertSame(404, $e[0], 'un código inexistente es 404, no revela nada más');
        $this->assertSame(429, end($e));
    }

    public function test_el_webhook_de_pagos_tiene_su_propio_limitador_por_ip(): void
    {
        $e = $this->repetir(121, fn () => $this->postJson('/api/pagos/webhook', ['type' => 'payment']));
        $this->assertSame(401, $e[0], 'sin firma, 401');
        $this->assertSame(429, end($e));
    }
}
