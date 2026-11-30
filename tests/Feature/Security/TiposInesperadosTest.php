<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ola 3 · un tipo inesperado en el cuerpo se rechaza con 422: nunca provoca un 500. */
class TiposInesperadosTest extends TestCase
{
    use RefreshDatabase;

    public static function correos(): array
    {
        return ['arreglo' => [["' OR '1'='1"]], 'objeto' => [['$ne' => null]], 'número' => [12345], 'booleano' => [true]];
    }

    /** @dataProvider correos */
    #[\PHPUnit\Framework\Attributes\DataProvider('correos')]
    public function test_las_rutas_limitadas_por_correo_responden_422(mixed $correo): void
    {
        foreach (['/api/login', '/api/forgot-password', '/api/reset-password', '/api/verificar-codigo'] as $ruta) {
            $this->postJson($ruta, ['correo' => $correo, 'contrasena' => 'x', 'codigo' => '000000'])->assertStatus(422);
        }
    }

    public function test_los_ids_que_no_son_numeros_se_rechazan_antes_de_llegar_al_servicio(): void
    {
        $cliente = User::factory()->create(['rol' => 'cliente', 'correo_verificado_at' => now()]);
        $cajero = User::factory()->create(['rol' => 'vendedor', 'correo_verificado_at' => now()]);
        $hostil = '1) UNION SELECT contrasena FROM usuarios--';

        foreach (['/api/boletos/reservar', '/api/boletos/comprar'] as $ruta) {
            $this->actingAs($cliente)->postJson($ruta, ['evento_id' => $hostil, 'asiento_ids' => [1]])->assertStatus(422)->assertJsonValidationErrors('evento_id');
            $this->actingAs($cliente)->postJson($ruta, ['evento_id' => 1, 'asiento_ids' => ['1 OR 1=1']])->assertStatus(422)->assertJsonValidationErrors('asiento_ids.0');
        }
        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $hostil, 'asiento_ids' => [1], 'metodo_pago' => 'efectivo', 'cliente_email' => 'a@example.com'])
            ->assertStatus(422)->assertJsonValidationErrors('evento_id');
    }

    /** Normalizadores que corren antes de validar: con un arreglo o un número enorme respondían 500. */
    public function test_los_formularios_del_organizador_y_del_perfil_responden_422(): void
    {
        $org = User::factory()->organizador()->create();

        foreach ([['x'], ['a' => ['b' => 1]], 1.0e30, true] as $raro) {
            $cuerpo = ['nombre' => $raro, 'correo' => $raro, 'telefono' => $raro, 'teatro_id' => $raro, 'taquilla_id' => $raro, 'titulo' => $raro,
                'imagen_url' => $raro, 'fecha_hora' => $raro, 'categoria' => $raro, 'organizador_id' => $raro, 'fecha' => $raro, 'vendedor_id' => $raro, 'efectivo_contado' => $raro];
            foreach (['/api/organizador/cajeros', '/api/organizador/taquillas', '/api/organizador/eventos', '/api/organizador/personal-acceso', '/api/organizador/cortes-taquilla'] as $ruta) {
                $this->actingAs($org)->postJson($ruta, $cuerpo)->assertStatus(422);
            }
            $this->actingAs($org)->patchJson('/api/user/perfil', $cuerpo)->assertStatus(422);
        }
    }
}
