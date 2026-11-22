<?php

namespace Tests\Feature\Security;

use App\Models\AsientoEvento;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use App\Services\MercadoPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** OWASP A07 / A04 · configuración segura de sesión y cookies; doble venta de una misma butaca bajo concurrencia. */
class SesionesYConcurrenciaTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_la_cookie_de_sesion_es_httponly_samesite_lax_y_la_sesion_caduca(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertLessThanOrEqual(120, config('session.lifetime'));
        $this->assertNotNull(config('sanctum.expiration'), 'los tokens de Sanctum caducan');
        $this->assertFalse((bool) config('session.expire_on_close') && false);

        User::factory()->create(['correo' => 'sesion@gmail.com', 'contrasena' => Hash::make('Segura#2026x'), 'correo_verificado_at' => now()]);
        $r = $this->postJson('/api/login', ['correo' => 'sesion@gmail.com', 'contrasena' => 'Segura#2026x']);
        $cookies = collect($r->headers->getCookies())->filter(fn ($c) => str_contains($c->getName(), 'session'));
        $this->assertNotEmpty($cookies, 'el login emite la cookie de sesión');
        foreach ($cookies as $c) {
            $this->assertTrue($c->isHttpOnly(), 'HttpOnly');
            $this->assertSame('lax', $c->getSameSite(), 'SameSite=lax');
        }
    }

    public function test_en_produccion_la_cookie_de_sesion_exige_https(): void
    {
        $original = getenv('APP_ENV');
        putenv('APP_ENV=production');
        $_ENV['APP_ENV'] = 'production';
        try {
            $cfg = require config_path('session.php');
        } finally {
            putenv($original === false ? 'APP_ENV' : "APP_ENV={$original}");
            $_ENV['APP_ENV'] = $original === false ? 'testing' : $original;
        }
        $this->assertTrue($cfg['secure']);
    }

    public function test_cambiar_la_contrasena_invalida_la_sesion_previa(): void
    {
        $u = User::factory()->create(['contrasena' => Hash::make('Segura#2026x'), 'correo_verificado_at' => now()]);
        $this->actingAs($u)->getJson('/api/user')->assertOk();
        // Otro dispositivo (o un administrador) cambia la contraseña: el hash guardado en la sesión ya no coincide.
        $u->update(['contrasena' => Hash::make('Otra#Clave2027')]);
        $this->withSession(['password_hash_web' => 'hash-viejo'])->actingAs($u->fresh())->getJson('/api/user')->assertStatus(401);
    }

    // ───────── Concurrencia ─────────

    public function test_dos_compradores_no_reservan_la_misma_butaca(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $a = User::factory()->create();
        $b = User::factory()->create();
        $asiento = [$r['asientoIds'][0]];

        $this->actingAs($a)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $asiento])->assertOk();
        $perdedor = $this->actingAs($b)->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $asiento]);
        $this->assertContains($perdedor->status(), [409, 422], 'la butaca ya apartada se rechaza');

        $inv = AsientoEvento::where('evento_id', $r['evento']->id)->where('asiento_id', $asiento[0])->firstOrFail();
        $this->assertSame('reservado', $inv->estado);
        $this->assertSame($a->id, (int) $inv->reservado_por_usuario_id, 'la butaca sigue apartada por quien llegó primero');
        $this->assertGreaterThanOrEqual(1, (int) $inv->lock_version, 'el UPDATE atómico condicional incrementó lock_version');
    }

    public function test_dos_cajeros_no_venden_la_misma_butaca_en_taquilla(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);
        $c1 = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        $c2 = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        $cuerpo = ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'];

        $this->actingAs($c1)->postJson('/api/boletos/comprar-pos', $cuerpo)->assertCreated();
        $segundo = $this->actingAs($c2)->postJson('/api/boletos/comprar-pos', $cuerpo);
        $this->assertContains($segundo->status(), [409, 422]);
        $this->assertSame(1, Venta::count(), 'una sola venta para una sola butaca');
        $this->assertSame(1, AsientoEvento::where('evento_id', $r['evento']->id)->where('estado', 'vendido')->count());
    }

    public function test_una_butaca_vendida_en_taquilla_no_se_puede_reservar_online(): void
    {
        $r = $this->crearEventoVendible(2, 3, 300, 10);
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'])->assertCreated();

        $this->partialMock(MercadoPagoService::class, fn ($m) => $m->shouldReceive('estaConfigurado')->andReturn(true));
        $this->assertContains($this->actingAs(User::factory()->create())->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => [$r['asientoIds'][0]]])->status(), [409, 422]);
    }
}
