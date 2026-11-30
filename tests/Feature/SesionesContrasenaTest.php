<?php

namespace Tests\Feature;

use App\Http\Middleware\InvalidarSesionSiCambiaContrasena;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** RNF-09 · una sesión cuyo hash de contraseña ya no coincide con el del usuario deja de ser válida. */
class SesionesContrasenaTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(): User
    {
        return User::factory()->create(['contrasena' => 'Vieja#2026', 'rol' => 'cliente', 'correo_verificado_at' => now()]);
    }

    public function test_una_sesion_con_el_hash_vigente_sigue_valida(): void
    {
        $u = $this->usuario();

        $this->withSession(['password_hash_web' => $u->getAuthPassword()])->actingAs($u)->getJson('/api/user')->assertOk();
    }

    /** Ejecuta el middleware con un usuario en el guard `web` y una sesión que guardó `$hashEnSesion`. */
    private function pasar(User $u, ?string $hashEnSesion): array
    {
        $request = Request::create('/api/user');
        $store = app('session')->driver();
        $store->start();
        if ($hashEnSesion !== null) {
            $store->put('password_hash_web', $hashEnSesion);
        }
        $request->setLaravelSession($store);
        Auth::guard('web')->setUser($u);

        try {
            app(InvalidarSesionSiCambiaContrasena::class)->handle($request, fn () => response('ok'));
        } catch (AuthenticationException) {
            // la petición en curso también se rechaza: aquí solo interesa el estado resultante
        }

        return [Auth::guard('web')->user(), $store->get('password_hash_web')];
    }

    public function test_la_sesion_recien_iniciada_por_el_guard_sigue_valida(): void
    {
        $u = $this->usuario();
        $request = Request::create('/api/user');
        $store = app('session')->driver();
        $store->start();
        $request->setLaravelSession($store);
        $guard = Auth::guard('web');
        $guard->setRequest($request);
        $guard->login($u);                     // escribe la huella con el formato del framework
        $huella = $store->get('password_hash_web');
        $guard->setUser($u);

        app(InvalidarSesionSiCambiaContrasena::class)->handle($request, fn () => response('ok'));

        $this->assertSame($u->id, $guard->user()?->id);
        $this->assertSame($huella, $store->get('password_hash_web'));
    }

    public function test_una_sesion_con_el_hash_de_una_contrasena_anterior_se_cierra(): void
    {
        [$usuario, $hash] = $this->pasar($this->usuario(), 'hash-de-la-contrasena-anterior');

        $this->assertNull($usuario);
        $this->assertNull($hash);   // la sesión se vació
    }

    public function test_el_hash_vigente_no_cierra_la_sesion(): void
    {
        $u = $this->usuario();

        [$usuario] = $this->pasar($u, $u->getAuthPassword());

        $this->assertSame($u->id, $usuario?->id);
    }

    public function test_el_cambio_propio_deja_a_la_sesion_actual_con_el_hash_nuevo(): void
    {
        $u = $this->usuario();
        $hashViejo = $u->getAuthPassword();
        $request = Request::create('/api/user/contrasena', 'PUT');
        $store = app('session')->driver();
        $store->start();
        $store->put('password_hash_web', $hashViejo);
        $request->setLaravelSession($store);
        Auth::guard('web')->setUser($u);

        app(InvalidarSesionSiCambiaContrasena::class)->handle($request, function () use ($u) {
            $u->contrasena = 'Nueva#2026x';   // lo que hace el controlador (y luego `logoutOtherDevices`)
            $u->save();

            return response('ok');
        });

        $this->assertNotSame($hashViejo, $store->get('password_hash_web'));
        $this->assertSame(Auth::guard('web')->hashPasswordForCookie($u->fresh()->getAuthPassword()), $store->get('password_hash_web'));
    }

    public function test_la_primera_peticion_de_una_sesion_guarda_el_hash_actual(): void
    {
        $u = $this->usuario();

        $this->actingAs($u)->getJson('/api/user')->assertOk();

        $this->assertSame(Auth::guard('web')->hashPasswordForCookie($u->getAuthPassword()), session('password_hash_web'));
    }
}
