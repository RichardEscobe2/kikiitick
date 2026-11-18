<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LimiteBoletosTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservar_y_comprar_en_linea_rechazan_mas_de_7_asientos(): void
    {
        $cliente = User::factory()->create();
        $payload = ['evento_id' => 1, 'asiento_ids' => range(1, 8)];

        $this->actingAs($cliente)->postJson('/api/boletos/reservar', $payload)
            ->assertStatus(422)->assertJsonValidationErrors('asiento_ids');
        $this->actingAs($cliente)->postJson('/api/boletos/comprar', $payload + ['metodo_pago' => 'tarjeta'])
            ->assertStatus(422)->assertJsonValidationErrors('asiento_ids');
    }
}
