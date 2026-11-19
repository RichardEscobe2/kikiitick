<?php

namespace Tests\Feature;

use App\Models\Suscripcion;
use App\Models\Teatro;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La siembra de demostración refleja el modelo nuevo: suscripción vigente, personal de puerta y factorías por rol. */
class SiembraRefactorizacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_factorias_de_rol_vendedor_y_acceso(): void
    {
        $this->assertSame('vendedor', User::factory()->vendedor()->create()->rol);
        $this->assertSame('acceso', User::factory()->acceso()->create()->rol);
    }

    public function test_siembra_crea_suscripcion_vigente_vinculada_a_todos_los_recintos_del_organizador(): void
    {
        $this->seed(DatabaseSeeder::class);

        $org = User::where('correo', 'organizador@kikiitick.com')->firstOrFail();
        $susc = Suscripcion::where('usuario_id', $org->id)->firstOrFail();

        $this->assertSame('activa', $susc->estatus);
        $this->assertTrue($susc->vigente_hasta->isFuture());
        $this->assertSame('25.00', $susc->comision_por_boleto, 'coincide con la comisión que ya usan los eventos sembrados');
        $this->assertSame(3, Teatro::where('usuario_id', $org->id)->count());
        $this->assertSame(3, Teatro::where('suscripcion_id', $susc->id)->count());
    }

    public function test_siembra_incluye_personal_de_acceso_del_organizador_y_datos_fiscales_del_cliente(): void
    {
        $this->seed(DatabaseSeeder::class);

        $org = User::where('correo', 'organizador@kikiitick.com')->firstOrFail();
        $acceso = User::where('correo', 'acceso@kikiitick.com')->firstOrFail();
        $this->assertSame('acceso', $acceso->rol);
        $this->assertSame($org->id, $acceso->organizador_padre_id);

        $cliente = User::where('correo', 'cliente@kikiitick.com')->firstOrFail();
        $this->assertSame('XAXX010101000', $cliente->datosFiscales->rfc);
    }
}
