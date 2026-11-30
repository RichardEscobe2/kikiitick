<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Notifications\AvisoDePago;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** M-06 · la vigilancia del servidor avisa a los administradores, sin repetir el mismo aviso. */
class AlertaOperativaTest extends TestCase
{
    use RefreshDatabase;

    public function test_avisa_a_los_administradores_una_sola_vez_por_problema(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['rol' => 'admin']);
        $cliente = User::factory()->create();

        $this->artisan('kikiitick:alerta', ['mensaje' => 'Disco al 91%'])->assertSuccessful();
        $this->artisan('kikiitick:alerta', ['mensaje' => 'Disco al 91%'])->assertSuccessful();
        $this->artisan('kikiitick:alerta', ['mensaje' => 'El último respaldo falló'])->assertSuccessful();

        Notification::assertSentToTimes($admin, AvisoDePago::class, 2);
        Notification::assertNotSentTo($cliente, AvisoDePago::class);
    }
}
