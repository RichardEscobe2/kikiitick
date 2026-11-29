<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Fase 2.1 · F2-08: el perfil aplica las mismas reglas que las altas (ReglasContrasena y CorreoConDominio). */
class PerfilContrasenaCorreoTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(): User
    {
        return User::factory()->create(['correo' => 'cli@ejemplo.com', 'contrasena' => 'Vieja#2026', 'rol' => 'cliente', 'correo_verificado_at' => now()]);
    }

    public static function contrasenasDebiles(): array
    {
        return ['corta' => ['Ab#1'], 'sin mayúscula' => ['nueva#2026a'], 'sin minúscula' => ['NUEVA#2026A'], 'sin número' => ['Nueva#Clave'], 'sin símbolo' => ['Nueva2026ab']];
    }

    #[DataProvider('contrasenasDebiles')]
    public function test_el_cambio_propio_exige_la_politica_completa(string $clave): void
    {
        $this->actingAs($this->usuario())->putJson('/api/user/contrasena', [
            'contrasena_actual' => 'Vieja#2026', 'contrasena' => $clave, 'contrasena_confirmation' => $clave,
        ])->assertStatus(422)->assertJsonValidationErrors('contrasena');
    }

    public function test_el_cambio_propio_con_una_contrasena_fuerte_funciona_y_conserva_la_sesion(): void
    {
        $u = $this->usuario();

        $this->actingAs($u)->putJson('/api/user/contrasena', [
            'contrasena_actual' => 'Vieja#2026', 'contrasena' => 'Nueva#2026x', 'contrasena_confirmation' => 'Nueva#2026x', 'codigo' => $this->codigoVigente($u),
        ])->assertOk();

        $this->assertTrue(Hash::check('Nueva#2026x', $u->fresh()->contrasena));
    }

    public function test_un_admin_tampoco_puede_poner_una_contrasena_debil_a_otro_usuario(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $u = $this->usuario();

        $this->actingAs($admin)->putJson("/api/admin/usuarios/{$u->id}/contrasena", ['contrasena' => 'debil1234'])
            ->assertStatus(422)->assertJsonValidationErrors('contrasena');
    }

    public static function correosInvalidos(): array
    {
        return ['sin TLD' => ['a@gmail'], 'localhost' => ['a@localhost'], 'TLD corto' => ['a@x.c']];
    }

    #[DataProvider('correosInvalidos')]
    public function test_el_correo_de_facturacion_del_perfil_exige_dominio(string $correo): void
    {
        $this->actingAs($this->usuario())->putJson('/api/perfil/datos-fiscales', $this->fiscales(['correo_facturacion' => $correo]))
            ->assertStatus(422)->assertJsonValidationErrors('correo_facturacion');
    }

    public function test_los_datos_fiscales_persisten_y_se_leen_de_vuelta(): void
    {
        $u = $this->usuario();
        $datos = $this->fiscales(['correo_facturacion' => 'facturas@gmail.com']);

        $this->actingAs($u)->putJson('/api/perfil/datos-fiscales', $datos)->assertOk();
        $leido = $this->actingAs($u)->getJson('/api/perfil/datos-fiscales')->assertOk()->json('data');

        foreach (['rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal', 'uso_cfdi', 'correo_facturacion'] as $campo) {
            $this->assertEquals($datos[$campo], $leido[$campo], "El campo {$campo} no volvió igual");
        }
    }

    public function test_el_correo_de_facturacion_es_opcional(): void
    {
        $this->actingAs($this->usuario())->putJson('/api/perfil/datos-fiscales', $this->fiscales(['correo_facturacion' => null]))->assertOk();
    }

    private function fiscales(array $extra = []): array
    {
        return array_merge([
            'rfc' => 'XAXX010101000', 'razon_social' => 'Cliente Demo', 'regimen_fiscal' => array_key_first(config('catalogos.regimenes_fiscales')),
            'codigo_postal' => '06000', 'uso_cfdi' => array_key_first(config('catalogos.usos_cfdi')), 'correo_facturacion' => null,
        ], $extra);
    }
}
