<?php

namespace Tests\Feature\Security;

use App\Models\Acceso;
use App\Models\Evento;
use App\Models\SolicitudComentario;
use App\Models\SolicitudOrganizador;
use App\Models\Taquilla;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\PosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/** OWASP A05 / A03 · cabeceras de seguridad HTTP, CORS sin orígenes abiertos con credenciales y entradas de texto libre sin marcado. */
class SecurityHardeningTest extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private function assertCabeceras($r, string $donde): void
    {
        $this->assertSame('DENY', $r->headers->get('X-Frame-Options'), "{$donde}: X-Frame-Options");
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'), "{$donde}: nosniff");
        $this->assertSame('strict-origin-when-cross-origin', $r->headers->get('Referrer-Policy'), "{$donde}: Referrer-Policy");
        $this->assertStringContainsString('geolocation=(self)', (string) $r->headers->get('Permissions-Policy'), "{$donde}: Permissions-Policy");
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

    // ───────── Transporte (OSI 3/4): proxies de confianza y HTTPS ─────────

    public function test_un_cliente_no_puede_falsear_su_ip_con_x_forwarded_for_si_no_viene_de_un_proxy_de_confianza(): void
    {
        TrustProxies::at(['10.0.0.1']);
        config(['kikitick.auth_throttle_por_minuto' => 3]);
        try {
            // Mismo atacante (REMOTE_ADDR real), distinta IP «falsa» en cada petición: el RateLimiter sigue contando su IP real.
            $estatus = [];
            for ($i = 0; $i < 5; $i++) {
                $estatus[] = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/api/login', ['correo' => 'a@gmail.com', 'contrasena' => 'x'], ['X-Forwarded-For' => "198.51.100.{$i}"])->status();
            }
            $this->assertContains(429, $estatus, 'el atacante no evade el límite cambiando X-Forwarded-For');

            // Y un proxy de confianza SÍ puede indicar la IP real del cliente.
            RateLimiter::clear('x');
            $r = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7']);
            Request::setTrustedProxies(['10.0.0.1'], Request::HEADER_X_FORWARDED_FOR);
            $this->assertSame('198.51.100.7', $r->ip());
            $r2 = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7']);
            $this->assertSame('203.0.113.9', $r2->ip(), 'un remitente que no es proxy de confianza no decide la IP');
        } finally {
            TrustProxies::at('*');
            Request::setTrustedProxies([], 0);
        }
    }

    public function test_en_produccion_http_se_redirige_a_https_y_el_health_check_queda_exento(): void
    {
        $this->app['env'] = 'production';
        $r = $this->get('http://localhost/evento/1');
        $r->assertStatus(308);
        $this->assertStringStartsWith('https://', (string) $r->headers->get('Location'));
        $this->get('http://localhost/up')->assertOk();
        // Detrás del proxy de confianza, X-Forwarded-Proto: https cuenta como seguro y no hay bucle de redirección.
        $this->get('http://localhost/', ['X-Forwarded-Proto' => 'https'])->assertOk();
    }

    public function test_hsts_en_produccion_incluye_preload(): void
    {
        $this->app['env'] = 'production';
        $hsts = (string) $this->get('https://localhost/')->headers->get('Strict-Transport-Security');
        $this->assertSame('max-age=31536000; includeSubDomains; preload', $hsts);
    }

    public function test_cors_solo_permite_los_metodos_que_la_api_usa(): void
    {
        $this->assertSame(['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], config('cors.allowed_methods'));
    }

    // ───────── Presentación (OSI 6): cifrado en reposo y tokens impredecibles ─────────

    public function test_los_datos_personales_y_bancarios_se_guardan_cifrados_y_el_modelo_los_descifra(): void
    {
        $dueno = User::factory()->create(['telefono' => '5512345678']);
        $s = $this->solicitudEnEsperaPago($dueno, [1000], 5, 'cotizada');
        $s->update(['telefono_contacto' => '5598765432', 'datos_bancarios' => ['banco' => 'BBVA México', 'beneficiario' => 'KikiiTick SA', 'clabe' => '012180001234567899']]);

        $crudo = DB::table('solicitudes_organizador')->where('id', $s->id)->first();
        foreach ([$crudo->telefono_contacto, $crudo->datos_bancarios, $crudo->datos_bancarios_pago] as $valor) {
            $this->assertStringNotContainsString('012180001234567899', (string) $valor);
            $this->assertStringNotContainsString('BBVA', (string) $valor);
            $this->assertStringNotContainsString('5598765432', (string) $valor);
        }
        $this->assertStringNotContainsString('5512345678', (string) DB::table('usuarios')->where('id', $dueno->id)->value('telefono'));

        $fresca = SolicitudOrganizador::find($s->id);
        $this->assertSame('012180001234567899', $fresca->datos_bancarios['clabe']);
        $this->assertSame('5598765432', $fresca->telefono_contacto);
        $this->assertSame('+525512345678', $dueno->fresh()->telefono);
        // Las vistas siguen funcionando: el solicitante ve su cuenta descifrada en su propia solicitud.
        $this->actingAs($dueno)->getJson("/api/solicitudes-organizador/{$s->id}")->assertOk()->assertJsonPath('datos_bancarios.clabe', '012180001234567899');
    }

    public function test_los_qr_de_los_boletos_son_uuid_aleatorios_con_firma_hmac_no_enumerables(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $r['evento']->id, 'asiento_ids' => array_slice($r['asientoIds'], 0, 3), 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'])->assertCreated();

        $accesos = Acceso::orderBy('id')->get();
        $this->assertCount(3, $accesos);
        foreach ($accesos as $a) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $a->token_qr, 'UUID v4 (122 bits aleatorios)');
            $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', $a->numero_control);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a->hash_seguridad, 'HMAC-SHA256');
            $this->assertStringNotContainsString($a->hash_seguridad, json_encode($a->toArray()), 'la firma interna no sale en un JSON');
        }
        $this->assertCount(3, $accesos->pluck('token_qr')->unique());
        $this->assertNotSame($accesos[0]->hash_seguridad, hash('sha256', $accesos[0]->token_qr), 'la firma depende de la clave del servidor, no es un hash público');
        // Un token adivinado o secuencial no valida nada.
        $puerta = User::factory()->acceso()->create(['organizador_padre_id' => $r['organizador']->id]);
        foreach (['KT-000001', '1', '00000000-0000-4000-8000-000000000000'] as $falso) {
            $this->actingAs($puerta)->postJson('/api/accesos/validar', ['codigo' => $falso])->assertNotFound();
        }
    }

    // ───────── Fuga de información ─────────

    public function test_los_errores_no_exponen_trazas_rutas_sql_ni_versiones_en_produccion(): void
    {
        $this->mock(PosService::class, fn ($m) => $m->shouldReceive('contexto')->andThrow(new \RuntimeException('SELECT * FROM usuarios WHERE id = 1 /var/www/html/app/Secreto.php')));
        $this->app['env'] = 'production';
        config(['app.debug' => true]);
        (new AppServiceProvider($this->app))->boot();   // en producción el proveedor fuerza APP_DEBUG=false aunque .env traiga true
        $this->assertFalse(config('app.debug'));

        $r = $this->actingAs(User::factory()->vendedor()->create())->getJson('/api/pos/contexto')->assertStatus(500);
        $cuerpo = $r->getContent();
        foreach (['SELECT', 'usuarios', '/var/www', 'Secreto.php', 'trace', 'exception', 'file', 'line', 'Illuminate', 'vendor', phpversion()] as $fuga) {
            $this->assertStringNotContainsString($fuga, $cuerpo, "el error 500 no debe revelar «{$fuga}»");
        }
        $this->assertArrayNotHasKey('exception', (array) json_decode($cuerpo, true));

        foreach ([$this->getJson('/api/ruta-inexistente'), $this->getJson('/api/organizador/eventos'), $this->actingAs(User::factory()->create())->getJson('/api/organizador/eventos'), $this->actingAs(User::factory()->create())->postJson('/api/login', [])] as $respuesta) {
            $texto = $respuesta->getContent();
            $this->assertStringNotContainsString('/var/www', $texto);
            $this->assertStringNotContainsString('vendor/laravel', $texto);
            $this->assertStringNotContainsString('PHP_VERSION', $texto);
            $this->assertArrayNotHasKey('trace', (array) $respuesta->json());
        }
        $this->getJson('/api/ruta-inexistente')->assertNotFound()->assertJsonStructure(['message']);
        $this->assertNull($this->getJson('/api/catalogos')->headers->get('X-Powered-By'), 'sin versión de PHP en las cabeceras');
    }

    public function test_los_modelos_no_serializan_campos_sensibles(): void
    {
        $u = User::factory()->create(['codigo_verificacion' => '908070', 'telefono' => '5512345678']);
        $json = json_encode($u->fresh()->toArray());
        foreach (['contrasena', 'codigo_verificacion', 'remember_token', 'codigo_expira_en'] as $campo) {
            $this->assertStringNotContainsString("\"{$campo}\"", $json, "{$campo} no sale en un JSON de usuario");
        }
        $api = $this->actingAs($u)->getJson('/api/user')->assertOk()->getContent();
        $this->assertStringNotContainsString('contrasena', $api);
        $this->assertStringNotContainsString('908070', $api);

        $s = $this->solicitudEnEsperaPago($u, [1000], 5, 'cotizada');
        $doc = $this->documentoDe($s, 'identificacion_oficial');
        $this->assertStringNotContainsString('solicitudes/', json_encode($doc->toArray()), 'la ruta física del archivo no sale en un JSON');
        $this->assertArrayNotHasKey('ruta', $doc->toArray());
        $this->assertArrayNotHasKey('disco', $doc->toArray());
        $this->assertArrayNotHasKey('aceptacion_ip', $s->toArray());
        $this->assertArrayNotHasKey('aceptacion_huella', $s->toArray());
    }
}
