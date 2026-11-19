<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\SolicitudOrganizador;
use App\Models\Taquilla;
use App\Models\Teatro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** RBAC centralizado: middleware `rol:` y Policies (admin / dueño aprobado / ajeno / cajero / cliente). */
class PoliticasAutorizacionTest extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, RefreshDatabase;

    private function puede(User $u, string $ability, mixed $arg): bool
    {
        return Gate::forUser($u)->allows($ability, $arg);
    }

    // ───────── middleware rol: ─────────

    // Las rutas reales (no una de prueba): el catch-all de la SPA se registra primero y taparía una ruta añadida al vuelo.

    public function test_grupo_rol_admin_solo_deja_pasar_al_administrador(): void
    {
        $this->getJson('/api/admin/auditoria')->assertUnauthorized();
        foreach ([User::factory()->create(), User::factory()->vendedor()->create(), User::factory()->acceso()->create(), User::factory()->organizador()->create()] as $u) {
            $this->actingAs($u)->getJson('/api/admin/auditoria')->assertForbidden()
                ->assertJsonPath('message', fn ($m) => str_contains($m, 'administrador'));
        }
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/auditoria')->assertOk();
    }

    public function test_grupo_rol_organizador_admin_deja_pasar_a_organizador_aprobado_y_admin(): void
    {
        $this->getJson('/api/suscripcion')->assertUnauthorized();
        foreach ([User::factory()->create(), User::factory()->vendedor()->create(), User::factory()->acceso()->create()] as $u) {
            $this->actingAs($u)->getJson('/api/suscripcion')->assertForbidden();
        }
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/suscripcion')->assertOk();
        $this->actingAs(User::factory()->organizador()->create())->getJson('/api/suscripcion')->assertOk();
    }

    public function test_organizador_no_aprobado_queda_fuera_aunque_tenga_el_rol(): void
    {
        foreach (['pendiente', 'rechazado', 'ninguno'] as $estatus) {
            $this->actingAs(User::factory()->organizador()->estatusOrganizador($estatus)->create())
                ->getJson('/api/suscripcion')->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'organizador aprobada'));
        }
    }

    public function test_las_rutas_del_pos_declaran_el_middleware_de_rol_y_responden_403_a_otros_roles(): void
    {
        foreach (['api/pos/contexto' => 'GET', 'api/boletos/comprar-pos' => 'POST'] as $uri => $metodo) {
            $ruta = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array($metodo, $r->methods(), true));
            $this->assertContains('rol:vendedor,organizador,admin', $ruta->gatherMiddleware(), $uri);
        }

        foreach ([User::factory()->create(), User::factory()->acceso()->create()] as $u) {
            $this->actingAs($u)->getJson('/api/pos/contexto')->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'taquilla'));
            $this->actingAs($u)->postJson('/api/boletos/comprar-pos', [])->assertForbidden();
        }
    }

    public function test_los_alias_antiguos_ya_no_existen(): void
    {
        $alias = app('router')->getMiddleware();
        $this->assertArrayNotHasKey('admin', $alias);
        $this->assertArrayNotHasKey('organizador', $alias);
        $this->assertArrayHasKey('rol', $alias);
    }

    // ───────── TeatroPolicy ─────────

    public function test_teatro_policy(): void
    {
        $dueno = User::factory()->organizador()->create();
        $ajeno = User::factory()->organizador()->create();
        $pendiente = User::factory()->organizador()->estatusOrganizador('pendiente')->create();
        $teatro = Teatro::create(['usuario_id' => $dueno->id, 'nombre' => 'A', 'ubicacion' => 'x', 'capacidad_total' => 1]);
        $admin = User::factory()->admin()->create();

        foreach (['view', 'update', 'delete'] as $a) {
            $this->assertTrue($this->puede($admin, $a, $teatro), "admin {$a}");
            $this->assertTrue($this->puede($dueno, $a, $teatro), "dueño {$a}");
            $this->assertFalse($this->puede($ajeno, $a, $teatro), "ajeno {$a}");
            $this->assertFalse($this->puede(User::factory()->create(), $a, $teatro), "cliente {$a}");
        }
        $this->assertFalse($this->puede(User::factory()->organizador()->estatusOrganizador('pendiente')->create(['id' => $pendiente->id + 100]), 'update', $teatro));
        // Un organizador NO crea recintos por su cuenta (modelo SaaS): solo el admin.
        $this->assertTrue($this->puede($admin, 'create', Teatro::class));
        $this->assertFalse($this->puede($dueno, 'create', Teatro::class));
    }

    public function test_dueno_con_organizador_pendiente_pierde_acceso_a_su_recinto(): void
    {
        $u = User::factory()->organizador()->estatusOrganizador('pendiente')->create();
        $teatro = Teatro::create(['usuario_id' => $u->id, 'nombre' => 'A', 'ubicacion' => 'x', 'capacidad_total' => 1]);
        $this->assertFalse($this->puede($u, 'update', $teatro));
    }

    // ───────── EventoPolicy / LayoutRecintoPolicy / TaquillaPolicy ─────────

    public function test_evento_layout_y_taquilla_siguen_al_dueno_del_recinto(): void
    {
        $r = $this->crearEventoVendible();
        $dueno = $r['organizador'];
        $ajeno = User::factory()->organizador()->create();
        $admin = User::factory()->admin()->create();
        $layout = LayoutRecinto::findOrFail($r['evento']->layout_id);
        $taquilla = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'T1']);

        foreach ([[$r['evento'], ['view', 'update', 'delete']], [$layout, ['view', 'update', 'publicar', 'clonar']], [$taquilla, ['view', 'update', 'delete']]] as [$modelo, $abilities]) {
            foreach ($abilities as $a) {
                $this->assertTrue($this->puede($admin, $a, $modelo), get_class($modelo)." admin {$a}");
                $this->assertTrue($this->puede($dueno, $a, $modelo), get_class($modelo)." dueño {$a}");
                $this->assertFalse($this->puede($ajeno, $a, $modelo), get_class($modelo)." ajeno {$a}");
            }
        }
    }

    public function test_evento_de_un_recinto_archivado_sigue_siendo_gestionable_por_su_dueno(): void
    {
        $r = $this->crearEventoVendible();
        $r['teatro']->delete(); // soft delete
        $this->assertTrue($this->puede($r['organizador'], 'view', Evento::findOrFail($r['evento']->id)));
    }

    public function test_gestionar_cajero_solo_el_organizador_padre_o_admin(): void
    {
        $org = User::factory()->organizador()->create();
        $otro = User::factory()->organizador()->create();
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $org->id]);

        $this->assertTrue(Gate::forUser($org)->allows('gestionarCajero', [Taquilla::class, $cajero]));
        $this->assertTrue(Gate::forUser(User::factory()->admin()->create())->allows('gestionarCajero', [Taquilla::class, $cajero]));
        $this->assertFalse(Gate::forUser($otro)->allows('gestionarCajero', [Taquilla::class, $cajero]));
        $this->assertFalse(Gate::forUser($cajero)->allows('gestionarCajero', [Taquilla::class, $cajero]));
    }

    // ───────── SolicitudOrganizadorPolicy ─────────

    public function test_solicitud_policy_dueno_ve_y_responde_admin_solo_ve(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente);

        $this->assertTrue($this->puede($cliente, 'view', $s));
        $this->assertTrue($this->puede(User::factory()->admin()->create(), 'view', $s));
        $this->assertFalse($this->puede(User::factory()->create(), 'view', $s));

        foreach (['responder', 'reportarPago', 'subirDocumento'] as $a) {
            $this->assertTrue($this->puede($cliente, $a, $s), "dueño {$a}");
            $this->assertFalse($this->puede(User::factory()->admin()->create(), $a, $s), "admin no responde por el solicitante: {$a}");
            $this->assertFalse($this->puede(User::factory()->create(), $a, $s), "ajeno {$a}");
        }
    }

    public function test_solicitud_cerrada_ya_no_admite_documentos_ni_respuestas(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, estatus: 'rechazada');
        $this->assertTrue($this->puede($cliente, 'view', $s));
        $this->assertFalse($this->puede($cliente, 'subirDocumento', $s));
        $this->assertFalse($this->puede($cliente, 'responder', $s));
        $this->assertInstanceOf(SolicitudOrganizador::class, $s);
    }
}
