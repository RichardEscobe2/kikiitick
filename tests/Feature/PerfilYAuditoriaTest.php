<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PerfilYAuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private array $archivosLogTemporales = [];

    protected function tearDown(): void
    {
        foreach ($this->archivosLogTemporales as $archivo) {
            @unlink($archivo);
        }
        parent::tearDown();
    }

    // ==========================================================
    // PATCH /api/user/perfil
    // ==========================================================

    public function test_invitado_no_puede_actualizar_perfil(): void
    {
        $response = $this->patchJson('/api/user/perfil', ['nombre' => 'Alguien']);

        $response->assertStatus(401);
    }

    public function test_usuario_puede_actualizar_su_perfil(): void
    {
        $usuario = User::factory()->create(['nombre' => 'Nombre Viejo', 'telefono' => null]);

        $response = $this->actingAs($usuario)->patchJson('/api/user/perfil', [
            'nombre' => 'Nombre Nuevo',
            'telefono' => '5512345678',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('user.nombre', 'Nombre Nuevo')
            ->assertJsonPath('user.telefono', '+525512345678');

        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'nombre' => 'Nombre Nuevo']);
        $this->assertSame('+525512345678', $usuario->fresh()->telefono, 'el modelo lo descifra');
        $this->assertStringNotContainsString('5512345678', (string) DB::table('usuarios')->where('id', $usuario->id)->value('telefono'), 'en la base el teléfono está cifrado');
    }

    public function test_perfil_permite_telefono_vacio_por_ser_opcional(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario)->patchJson('/api/user/perfil', [
            'nombre' => 'Solo Nombre',
            'telefono' => '',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'telefono' => null]);
    }

    public function test_rechaza_telefono_invalido_en_perfil(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario)->patchJson('/api/user/perfil', [
            'nombre' => 'Alguien',
            'telefono' => '12345', // no son 10 dígitos
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['telefono']);
    }

    public function test_el_perfil_ignora_el_rfc_que_vive_en_datos_fiscales(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->patchJson('/api/user/perfil', ['nombre' => 'Alguien', 'rfc' => 'XAXX010101000'])
            ->assertOk()->assertJsonMissingPath('user.rfc');
        $this->assertFalse(Schema::hasColumn('usuarios', 'rfc'));
    }

    public function test_rechaza_nombre_vacio_en_perfil(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario)->patchJson('/api/user/perfil', ['nombre' => '']);

        $response->assertStatus(422)->assertJsonValidationErrors(['nombre']);
    }

    public function test_perfil_no_permite_cambiar_correo_ni_rol_via_mass_assignment(): void
    {
        $usuario = User::factory()->create(['rol' => 'cliente']);
        $correoOriginal = $usuario->correo;

        $response = $this->actingAs($usuario)->patchJson('/api/user/perfil', [
            'nombre' => 'Alguien',
            'correo' => 'hackeado@ejemplo.com',
            'rol' => 'admin',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('usuarios', [
            'id' => $usuario->id,
            'correo' => $correoOriginal, // sin cambios
            'rol' => 'cliente',       // sin cambios
        ]);
    }
}
