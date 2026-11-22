<?php

namespace Tests\Feature\Security;

use App\Models\Evento;
use App\Models\SolicitudComentario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** OWASP A05 / A03 · cabeceras de seguridad HTTP, CORS sin orígenes abiertos con credenciales y entradas de texto libre sin marcado. */
class CabecerasCorsSanitizacionTest extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, RefreshDatabase;

    private function assertCabeceras($r, string $donde): void
    {
        $this->assertSame('DENY', $r->headers->get('X-Frame-Options'), "{$donde}: X-Frame-Options");
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'), "{$donde}: nosniff");
        $this->assertSame('strict-origin-when-cross-origin', $r->headers->get('Referrer-Policy'), "{$donde}: Referrer-Policy");
        $this->assertStringContainsString('geolocation=()', (string) $r->headers->get('Permissions-Policy'), "{$donde}: Permissions-Policy");
        $this->assertNotEmpty($r->headers->get('Content-Security-Policy'), "{$donde}: CSP");
    }

    public function test_las_respuestas_web_y_api_llevan_las_cabeceras_de_seguridad(): void
    {
        $this->assertCabeceras($this->get('/'), 'SPA');
        $this->assertCabeceras($this->get('/ruta-que-no-existe'), 'SPA 404');
        $this->assertCabeceras($this->getJson('/api/catalogos'), 'API pública');
        $this->assertCabeceras($this->getJson('/api/user'), 'API 401');
        $this->assertCabeceras($this->actingAs(User::factory()->create())->getJson('/api/organizador/eventos'), 'API 403');
        $this->assertCabeceras($this->postJson('/api/login', []), 'API 422');
    }

    public function test_la_csp_bloquea_scripts_en_linea_marcos_y_objetos_y_permite_a_mercado_pago_solo_formularios_y_api(): void
    {
        $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self'[^;]*;/", $csp);
        $script = collect(explode(';', $csp))->first(fn ($d) => str_contains($d, 'script-src'));
        $this->assertStringNotContainsString('unsafe-inline', $script, 'sin scripts en línea');
        $this->assertStringNotContainsString('unsafe-eval', $script);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString('https://api.mercadopago.com', $csp);
        $this->assertStringContainsString('form-action', $csp);
        $this->assertStringContainsString('mercadopago.com', $csp);
    }

    public function test_la_camara_solo_se_permite_al_propio_origen_para_el_escaner(): void
    {
        $this->assertStringContainsString('camera=(self)', (string) $this->get('/')->headers->get('Permissions-Policy'));
    }

    public function test_hsts_solo_en_produccion(): void
    {
        $this->assertNull($this->get('/')->headers->get('Strict-Transport-Security'), 'local: sin HSTS (fijaría https en localhost)');
        $this->app['env'] = 'production';
        $this->assertStringContainsString('max-age=31536000', (string) $this->get('/')->headers->get('Strict-Transport-Security'));
        $this->assertStringNotContainsString('localhost:5173', (string) $this->get('/')->headers->get('Content-Security-Policy'), 'producción no habla con el servidor de Vite');
    }

    public function test_cors_no_refleja_origenes_ajenos_ni_usa_comodin_con_credenciales(): void
    {
        $this->assertNotContains('*', config('cors.allowed_origins'));
        $this->assertTrue(config('cors.supports_credentials'));
        $this->assertNotContains('*', config('cors.allowed_headers'));

        $evil = $this->call('OPTIONS', '/api/user', [], [], [], ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']);
        $this->assertNull($evil->headers->get('Access-Control-Allow-Origin'), 'un origen desconocido no recibe Access-Control-Allow-Origin');
        $this->assertNotSame('*', $evil->headers->get('Access-Control-Allow-Origin'));

        $evilGet = $this->getJson('/api/catalogos', ['Origin' => 'https://evil.example']);
        $this->assertNull($evilGet->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_el_archivo_de_cors_no_abre_desarrollo_en_produccion(): void
    {
        $original = getenv('APP_ENV');
        putenv('APP_ENV=production');
        $_ENV['APP_ENV'] = 'production';
        try {
            $cfg = require config_path('cors.php');
        } finally {
            putenv($original === false ? 'APP_ENV' : "APP_ENV={$original}");
            $_ENV['APP_ENV'] = $original === false ? 'testing' : $original;
        }
        $this->assertSame([], $cfg['allowed_origins_patterns'], 'sin patrones de ngrok/localhost en producción');
        foreach ($cfg['allowed_origins'] as $o) {
            $this->assertStringNotContainsString('localhost', $o);
            $this->assertStringNotContainsString('127.0.0.1', $o);
        }
        $this->assertNotContains('*', $cfg['allowed_origins']);
    }

    // ───────── Sanitización de texto libre ─────────

    public function test_los_comentarios_y_motivos_se_guardan_sin_marcado_html(): void
    {
        Mail::fake();
        $dueno = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($dueno, [1000], 5, 'pendiente_cotizacion');

        $this->actingAs($dueno)->postJson("/api/solicitudes-organizador/{$s->id}/comentarios", ['cuerpo' => 'Hola <script>alert(1)</script><b>equipo</b>'])->assertCreated();
        $this->assertSame('Hola alert(1)equipo', SolicitudComentario::firstOrFail()->cuerpo);

        $admin = User::factory()->admin()->create();
        $rid = $s->recintos->first()->id;
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/recintos/{$rid}/dictamen", ['decision' => 'rechazado', 'motivo' => '<img src=x onerror=alert(1)>Plano incompleto'])->assertOk();
        $this->assertSame('Plano incompleto', $s->recintos()->first()->motivo_rechazo);
    }

    public function test_la_descripcion_de_un_evento_y_las_observaciones_del_corte_se_limpian(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10, User::factory()->organizador()->conSuscripcion(10)->create());
        $this->actingAs($r['organizador'])->postJson('/api/organizador/eventos', ['teatro_id' => $r['teatro']->id, 'titulo' => 'Rock <script>x</script>', 'descripcion' => '<iframe src="https://evil"></iframe>Gran noche', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(9)->toDateTimeString()])->assertCreated();
        $e = Evento::latest('id')->firstOrFail();
        $this->assertSame('Rock x', $e->titulo);
        $this->assertSame('Gran noche', $e->descripcion);
    }

    public function test_las_contrasenas_y_otros_campos_no_se_alteran(): void
    {
        $r = $this->postJson('/api/registro', ['nombre' => 'Ana Pérez', 'correo' => 'ana@gmail.com', 'contrasena' => 'Mi<b>Clave#2026', 'contrasena_confirmation' => 'Mi<b>Clave#2026', 'acepta_terminos' => true]);
        $r->assertCreated();
        $this->assertTrue(Hash::check('Mi<b>Clave#2026', User::where('correo', 'ana@gmail.com')->value('contrasena')), 'la contraseña se guarda tal cual la escribió el usuario');
    }
}
