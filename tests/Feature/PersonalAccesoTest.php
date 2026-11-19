<?php

namespace Tests\Feature;

use App\Models\AuditoriaEvento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** El organizador gestiona SOLO su personal de puerta (rol `acceso`): lista, alta, activar/desactivar y contraseña. */
class PersonalAccesoTest extends TestCase
{
    use RefreshDatabase;

    private User $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = User::factory()->organizador()->create();
    }

    private function alta(array $extra = [], ?User $como = null)
    {
        return $this->actingAs($como ?? $this->org)->postJson('/api/organizador/personal-acceso', array_merge(['nombre' => 'Laura Puerta', 'correo' => 'laura@puerta.mx'], $extra));
    }

    public function test_solo_organizador_aprobado_o_admin_accede(): void
    {
        $this->getJson('/api/organizador/personal-acceso')->assertUnauthorized();
        foreach ([User::factory()->create(), User::factory()->vendedor()->create(), User::factory()->acceso()->create(), User::factory()->organizador()->estatusOrganizador('pendiente')->create()] as $u) {
            $this->actingAs($u)->getJson('/api/organizador/personal-acceso')->assertForbidden();
        }
    }

    public function test_alta_crea_cuenta_acceso_ligada_al_organizador_con_contrasena_inicial_unica(): void
    {
        $r = $this->alta()->assertCreated()->assertJsonPath('correo', 'laura@puerta.mx');

        $u = User::findOrFail($r->json('id'));
        $this->assertSame(['acceso', $this->org->id], [$u->rol, $u->organizador_padre_id]);
        $this->assertNotNull($u->correo_verificado_at, 'entra sin OTP: el organizador le entrega la contraseña');
        $this->assertTrue(Hash::check($r->json('password_inicial'), $u->contrasena));
        $this->assertGreaterThanOrEqual(12, strlen($r->json('password_inicial')));
        $this->assertArrayNotHasKey('contrasena', $r->json());
    }

    public function test_la_contrasena_inicial_permite_iniciar_sesion(): void
    {
        $pw = $this->alta()->json('password_inicial');
        auth()->forgetGuards();
        auth()->shouldUse('web'); // actingAs dejó 'sanctum' como guard por defecto; el login real usa 'web'
        $this->postJson('/api/login', ['correo' => 'laura@puerta.mx', 'contrasena' => $pw])->assertOk();
    }

    public function test_validaciones_de_alta(): void
    {
        $this->alta(['nombre' => ''])->assertStatus(422)->assertJsonValidationErrors('nombre');
        $this->alta(['nombre' => 'Laura 123'])->assertStatus(422)->assertJsonValidationErrors('nombre');
        $this->alta(['correo' => 'no-correo'])->assertStatus(422)->assertJsonValidationErrors('correo');
        User::factory()->create(['correo' => 'dup@x.mx']);
        $this->alta(['correo' => 'dup@x.mx'])->assertStatus(422)->assertJsonValidationErrors('correo');
    }

    public function test_el_nombre_se_limpia_de_etiquetas_html(): void
    {
        $r = $this->alta(['nombre' => 'Laura <b>Pérez</b>'])->assertCreated();
        $this->assertSame('Laura Pérez', $r->json('nombre'));
    }

    public function test_el_listado_solo_trae_el_personal_acceso_propio_con_su_estado(): void
    {
        $mio = User::factory()->acceso()->create(['organizador_padre_id' => $this->org->id, 'nombre' => 'Mío']);
        $baja = User::factory()->acceso()->create(['organizador_padre_id' => $this->org->id, 'nombre' => 'Baja']);
        $baja->delete();
        User::factory()->acceso()->create(['organizador_padre_id' => User::factory()->organizador()->create()->id]); // ajeno
        User::factory()->vendedor()->create(['organizador_padre_id' => $this->org->id]);                            // cajero: no es personal de acceso

        $r = $this->actingAs($this->org)->getJson('/api/organizador/personal-acceso')->assertOk()->assertJsonCount(2);

        $porId = collect($r->json())->keyBy('id');
        $this->assertTrue($porId[$mio->id]['activo']);
        $this->assertFalse($porId[$baja->id]['activo']);
        $this->assertArrayNotHasKey('contrasena', $r->json('0'));
    }

    public function test_desactivar_y_reactivar_conserva_la_cuenta_y_bloquea_el_acceso_mientras_esta_inactiva(): void
    {
        $id = $this->alta()->json('id');
        $pw = 'Nueva-Clave-123';
        User::find($id)->update(['contrasena' => $pw]);

        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$id}", ['activo' => false])->assertOk()->assertJsonPath('activo', false);
        $this->assertNotNull(User::withTrashed()->find($id)->deleted_at);
        auth()->forgetGuards();
        $this->postJson('/api/login', ['correo' => 'laura@puerta.mx', 'contrasena' => $pw])->assertStatus(401);

        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$id}", ['activo' => true])->assertOk()->assertJsonPath('activo', true);
        $this->assertNull(User::find($id)->deleted_at);
    }

    public function test_editar_el_nombre(): void
    {
        $id = $this->alta()->json('id');
        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$id}", ['nombre' => 'Laura Gómez'])->assertOk()->assertJsonPath('nombre', 'Laura Gómez');
        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$id}", ['nombre' => ''])->assertStatus(422);
    }

    public function test_restablecer_contrasena_devuelve_una_nueva_una_sola_vez(): void
    {
        $alta = $this->alta();
        $id = $alta->json('id');

        $r = $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$id}/contrasena")->assertOk();

        $this->assertNotSame($alta->json('password_inicial'), $r->json('password_inicial'));
        $this->assertTrue(Hash::check($r->json('password_inicial'), User::find($id)->contrasena));
    }

    public function test_un_organizador_no_toca_el_personal_de_otro(): void
    {
        $ajeno = User::factory()->acceso()->create(['organizador_padre_id' => User::factory()->organizador()->create()->id]);

        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$ajeno->id}", ['activo' => false])->assertForbidden();
        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$ajeno->id}/contrasena")->assertForbidden();
        $this->assertNull($ajeno->fresh()->deleted_at);
    }

    public function test_no_se_puede_gestionar_con_este_endpoint_a_quien_no_es_personal_de_acceso(): void
    {
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $this->org->id]);
        $cliente = User::factory()->create();

        foreach ([$cajero, $cliente] as $u) {
            $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$u->id}", ['activo' => false])->assertNotFound();
        }
        $this->actingAs($this->org)->putJson('/api/organizador/personal-acceso/999999/contrasena')->assertNotFound();
    }

    public function test_el_admin_gestiona_el_de_cualquiera_y_da_de_alta_a_nombre_de_un_organizador(): void
    {
        $admin = User::factory()->admin()->create();
        $ajeno = User::factory()->acceso()->create(['organizador_padre_id' => $this->org->id]);

        $this->actingAs($admin)->putJson("/api/organizador/personal-acceso/{$ajeno->id}", ['activo' => false])->assertOk();

        $this->alta([], $admin)->assertStatus(422)->assertJsonValidationErrors('organizador_id');
        $r = $this->alta(['organizador_id' => $this->org->id], $admin)->assertCreated();
        $this->assertSame($this->org->id, User::find($r->json('id'))->organizador_padre_id);
    }

    public function test_cada_accion_queda_en_la_auditoria_sin_contrasenas(): void
    {
        $id = $this->alta()->json('id');
        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$id}", ['activo' => false]);
        $this->actingAs($this->org)->putJson("/api/organizador/personal-acceso/{$id}/contrasena");

        $acciones = AuditoriaEvento::where('categoria', 'gestion_taquilla')->orWhere('categoria', 'cambio_password')->pluck('accion')->all();
        $this->assertContains('Personal de acceso creado', $acciones);
        $this->assertContains('Personal de acceso desactivado', $acciones);
        $this->assertContains('Contraseña de personal de acceso restablecida', $acciones);
        $this->assertStringNotContainsString('password', json_encode(AuditoriaEvento::pluck('contexto')->all()));
    }
}
