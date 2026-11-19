<?php

namespace Database\Factories;

use App\Models\Suscripcion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Suscripcion> */
class SuscripcionFactory extends Factory
{
    protected $model = Suscripcion::class;

    public function definition(): array
    {
        return [
            'usuario_id' => User::factory()->organizador(),
            'monto_anual' => 48000,
            'comision_por_boleto' => 12,
            'vigente_desde' => today(),
            'vigente_hasta' => today()->addYear(),
            'estatus' => 'activa',
        ];
    }

    public function vencida(): static
    {
        return $this->state(fn () => ['vigente_desde' => today()->subYear()->subDay(), 'vigente_hasta' => today()->subDay(), 'estatus' => 'vencida']);
    }

    public function porVencer(int $dias = 10): static
    {
        return $this->state(fn () => ['vigente_hasta' => today()->addDays($dias), 'estatus' => 'por_vencer']);
    }
}
