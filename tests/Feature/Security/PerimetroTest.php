<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M-04, M-05, B-04 · nombre de host, cabeceras de proxy, CORS y límites en rutas con sesión. */
class PerimetroTest extends TestCase
{
    use RefreshDatabase;

    private function produccion(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://tickets.example.test', 'kikitick.hosts_adicionales' => 'otro.example.test']);
    }

    public function test_en_produccion_solo_se_atienden_los_nombres_propios(): void
    {
        $this->produccion();

        $this->get('https://tickets.example.test/api/catalogos')->assertOk();
        $this->get('https://otro.example.test/api/catalogos')->assertOk();
        $this->get('https://127.0.0.1/up')->assertOk();   // consulta de salud del contenedor
        $this->get('https://atacante.example/api/catalogos')->assertStatus(400);
    }

    public function test_x_forwarded_host_no_cambia_el_dominio_de_la_aplicacion(): void
    {
        $this->produccion();

        $this->withHeaders(['X-Forwarded-Host' => 'atacante.example'])->get('https://tickets.example.test/')->assertOk()->assertDontSee('atacante.example');
        $this->assertSame('tickets.example.test', request()->getHost());
    }

    public function test_cors_no_autoriza_dominios_ajenos(): void
    {
        $cors = require base_path('config/cors.php');

        $this->assertNotContains('https://kikiitick.com.mx', $cors['allowed_origins']);
    }

    public function test_las_rutas_con_sesion_tienen_limite_por_persona(): void
    {
        config(['kikitick.api_autenticada_por_minuto' => 2]);
        $u = User::factory()->create();

        $this->actingAs($u)->getJson('/api/notificaciones')->assertOk();
        $this->actingAs($u)->getJson('/api/notificaciones')->assertOk();
        $this->actingAs($u)->getJson('/api/notificaciones')->assertStatus(429);
        $this->actingAs(User::factory()->create())->getJson('/api/notificaciones')->assertOk();
    }
}
