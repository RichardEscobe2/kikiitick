<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * F1-06 · el límite del OTP (5 por minuto) no debe consumirse con el tráfico normal de la SPA: un throttle sin
 * nombre comparte contador con todos los demás `throttle:N,1` sin nombre de la misma IP, y el usuario recién
 * registrado veía «Too Many Attempts» al validar su código tras cargar la cartelera.
 */
class OtpThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_navegar_por_la_api_no_consume_el_limite_de_la_verificacion_otp(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/catalogos')->assertOk();
        }

        $this->postJson('/api/verificar-codigo', ['correo' => 'nadie@ejemplo.com', 'codigo' => '123456'])
            ->assertStatus(422);   // validación (el correo no existe), NO 429
    }

    public function test_la_verificacion_otp_sigue_limitada_a_5_intentos_por_minuto_y_correo(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/verificar-codigo', ['correo' => 'nadie@ejemplo.com', 'codigo' => '000000'])->assertStatus(422);
        }

        $this->postJson('/api/verificar-codigo', ['correo' => 'nadie@ejemplo.com', 'codigo' => '000000'])->assertStatus(429);
        // otro correo desde la misma IP no queda bloqueado por el anterior
        $this->postJson('/api/verificar-codigo', ['correo' => 'otro@ejemplo.com', 'codigo' => '000000'])->assertStatus(422);
    }
}
