<?php

namespace Tests\Feature;

use App\Models\AuditoriaEvento;
use App\Models\Teatro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GET /api/admin/usuarios: paginación, filtros por rol y estatus de organizador, búsqueda y resumen. */
class AdminUsuariosApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['nombre' => 'Rodrigo Valdés', 'correo' => 'r.valdes@kikiitick.mx']);
    }

    public function test_solo_el_admin_accede(): void
    {
        $this->getJson('/api/admin/usuarios')->assertUnauthorized();
        $this->actingAs(User::factory()->organizador()->create())->getJson('/api/admin/usuarios')->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson('/api/admin/usuarios/resumen')->assertForbidden();
    }

    public function test_listado_paginado_con_campos_utiles_y_sin_secretos(): void
    {
        User::factory()->count(30)->create();

        $r = $this->actingAs($this->admin)->getJson('/api/admin/usuarios?per_page=10')->assertOk();

        $r->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 31)->assertJsonPath('meta.last_page', 4)
            ->assertJsonStructure(['data' => [['id', 'nombre', 'correo', 'telefono', 'rol', 'estatus_organizador', 'taquilla', 'organizador_padre_id']]]);
        $this->assertStringNotContainsString('contrasena', $r->getContent());
        $this->assertStringNotContainsString('codigo_verificacion', $r->getContent());
    }

    public function test_filtros_por_rol_estatus_y_busqueda(): void
    {
        User::factory()->organizador()->create(['nombre' => 'Elena Castañeda', 'correo' => 'elena@cultura.org']);
        User::factory()->organizador()->estatusOrganizador('pendiente')->create(['nombre' => 'Carlos Morales']);
        User::factory()->vendedor()->create(['nombre' => 'Jorge Ramírez']);
        User::factory()->acceso()->create();
        User::factory()->count(2)->create();
        $total = fn (string $qs) => $this->actingAs($this->admin)->getJson("/api/admin/usuarios?{$qs}")->assertOk()->json('meta.total');

        $this->assertSame(2, $total('rol=organizador'));
        $this->assertSame(1, $total('rol=vendedor'));
        $this->assertSame(1, $total('rol=acceso'));
        $this->assertSame(1, $total('rol=organizador&estatus_organizador=pendiente'));
        $this->assertSame(1, $total('q=castañeda'));
        $this->assertSame(1, $total('q=elena@cultura'));
        $this->assertSame(0, $total('q=inexistente'));
    }

    public function test_filtros_invalidos_devuelven_422(): void
    {
        $this->actingAs($this->admin)->getJson('/api/admin/usuarios?rol=superusuario')->assertStatus(422);
        $this->actingAs($this->admin)->getJson('/api/admin/usuarios?estatus_organizador=x')->assertStatus(422);
        $this->actingAs($this->admin)->getJson('/api/admin/usuarios?per_page=1000')->assertStatus(422);
    }

    public function test_resumen_con_conteos_por_rol_organizadores_recintos_y_auditoria_de_hoy(): void
    {
        $org = User::factory()->organizador()->create();
        User::factory()->organizador()->estatusOrganizador('pendiente')->create();
        User::factory()->vendedor()->create();
        User::factory()->count(3)->create();
        Teatro::create(['usuario_id' => $org->id, 'nombre' => 'A', 'ubicacion' => 'x', 'capacidad_total' => 1]);
        AuditoriaEvento::create(['ocurrido_en' => now(), 'nivel' => 'INFO', 'categoria' => 'login', 'accion' => 'x']);
        AuditoriaEvento::create(['ocurrido_en' => now()->subDays(2), 'nivel' => 'INFO', 'categoria' => 'login', 'accion' => 'y']);

        $this->actingAs($this->admin)->getJson('/api/admin/usuarios/resumen')->assertOk()
            ->assertJsonPath('total', 7)
            ->assertJsonPath('por_rol.admin', 1)->assertJsonPath('por_rol.organizador', 2)->assertJsonPath('por_rol.vendedor', 1)
            ->assertJsonPath('por_rol.cliente', 3)->assertJsonPath('por_rol.acceso', 0)
            ->assertJsonPath('organizadores.aprobado', 1)->assertJsonPath('organizadores.pendiente', 1)
            ->assertJsonPath('recintos_activos', 1)->assertJsonPath('eventos_auditoria_hoy', 1);
    }

    public function test_cambiar_rol_acepta_acceso_y_rechaza_roles_desconocidos(): void
    {
        $u = User::factory()->create();
        $this->actingAs($this->admin)->putJson("/api/admin/usuarios/{$u->id}/rol", ['rol' => 'acceso'])->assertOk();
        $this->assertSame('acceso', $u->fresh()->rol);
        $this->actingAs($this->admin)->putJson("/api/admin/usuarios/{$u->id}/rol", ['rol' => 'dios'])->assertStatus(422);
    }
}
