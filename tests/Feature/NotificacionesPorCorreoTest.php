<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AvisoDePago;
use App\Notifications\IntentosDeAccesoNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ola 3 · las notificaciones por correo llegan de verdad. Sin `Notification::fake()`: con la simulación no se veía que el
 * canal de correo descartaba en silencio todo envío a un usuario (la columna se llama `correo`, no `email`).
 */
class NotificacionesPorCorreoTest extends TestCase
{
    use RefreshDatabase;

    private function enviados(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => [
            $m->getOriginalMessage()->getTo()[0]->getAddress(), $m->getOriginalMessage()->getSubject(),
        ])->all();
    }

    public function test_un_aviso_a_una_persona_sale_por_correo_a_su_direccion(): void
    {
        $admin = User::factory()->create(['rol' => 'admin', 'correo' => 'admin@example.com']);

        $admin->notify(new AvisoDePago('alerta_operativa', 'Alerta de operación', 'Disco lleno', '/'));

        $this->assertSame([['admin@example.com', 'Alerta de operación']], $this->enviados());
        $this->assertSame(1, $admin->notifications()->count());   // y además la campana
    }

    public function test_el_aviso_de_intentos_de_acceso_tambien_llega(): void
    {
        $u = User::factory()->create(['correo' => 'persona@example.com']);

        $u->notify(new IntentosDeAccesoNotification);

        $this->assertSame('persona@example.com', $this->enviados()[0][0]);
    }

    public function test_el_comando_de_alerta_escribe_a_los_administradores(): void
    {
        User::factory()->create(['rol' => 'admin', 'correo' => 'jefa@example.com']);

        $this->artisan('kikiitick:alerta', ['mensaje' => 'La web no responde'])->assertSuccessful();

        $this->assertSame('jefa@example.com', $this->enviados()[0][0]);
    }
}
