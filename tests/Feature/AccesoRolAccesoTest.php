<?php

namespace Tests\Feature;

use App\Models\Acceso;
use App\Models\User;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** R-02: la puerta la atiende el rol `acceso` (además del organizador dueño y el admin); el cajero vende pero ya no valida. */
class AccesoRolAccesoTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private array $r;

    private Acceso $boleto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->r = $this->crearEventoVendible(1, 3);
        $venta = app(CompraService::class)->comprarEnTaquilla($this->r['organizador'], $this->r['evento']->id, [$this->r['asientoIds'][0]], 'efectivo');
        $this->boleto = Acceso::where('venta_id', $venta->id)->firstOrFail();
    }

    private function validar(User $u, ?Acceso $b = null)
    {
        return $this->actingAs($u)->postJson('/api/accesos/validar', ['codigo' => ($b ?? $this->boleto)->token_qr]);
    }

    public function test_el_personal_de_acceso_del_organizador_valida(): void
    {
        $acceso = User::factory()->acceso()->create(['organizador_padre_id' => $this->r['organizador']->id]);

        $this->validar($acceso)->assertOk()->assertJsonPath('resultado', 'valido');
        $this->assertSame($acceso->id, $this->boleto->fresh()->validado_por_usuario_id);
    }

    public function test_el_personal_de_acceso_de_otro_organizador_no_valida(): void
    {
        $ajeno = User::factory()->acceso()->create(['organizador_padre_id' => User::factory()->organizador()->create()->id]);
        $this->validar($ajeno)->assertForbidden()->assertJsonPath('resultado', 'no_autorizado');
        $this->validar(User::factory()->acceso()->create())->assertForbidden();
    }

    public function test_el_cajero_vendedor_ya_no_valida_boletos(): void
    {
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $this->r['organizador']->id]);
        $this->validar($cajero)->assertForbidden()->assertJsonPath('resultado', 'no_autorizado');
        $this->assertSame('pendiente', $this->boleto->fresh()->estatus);
    }

    public function test_organizador_dueno_y_admin_siguen_validando_y_el_cliente_no(): void
    {
        $this->validar($this->r['organizador'])->assertOk();
        $this->validar(User::factory()->create())->assertForbidden();
        $this->validar(User::factory()->organizador()->create())->assertForbidden();
        $this->validar(User::factory()->admin()->create())->assertStatus(409); // ya utilizado, pero autorizado
    }
}
