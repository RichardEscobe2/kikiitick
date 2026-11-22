<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SolicitudRechazadaNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** T-01 · RF-25: la campana de la plataforma. */
class NotificacionesApiTest extends TestCase
{
    use RefreshDatabase;

    private function avisar(User $u, string $motivo = 'Documentos ilegibles en el expediente.'): void
    {
        $u->notify(new SolicitudRechazadaNotification(7, $motivo));
    }

    public function test_un_invitado_recibe_401(): void
    {
        $this->getJson('/api/notificaciones')->assertUnauthorized();
    }

    public function test_cada_usuario_ve_solo_las_suyas_con_el_contador_de_no_leidas(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->avisar($a);
        $this->avisar($a, 'Otro motivo suficientemente largo.');
        $this->avisar($b);

        $r = $this->actingAs($a)->getJson('/api/notificaciones')->assertOk();
        $this->assertCount(2, $r->json('data'));
        $this->assertSame(2, $r->json('no_leidas'));
        $this->assertSame('solicitud_rechazada', $r->json('data.0.tipo'));
        $this->assertSame('/solicitud/nueva', $r->json('data.0.url'));
        $this->assertStringContainsString('Motivo:', $r->json('data.0.mensaje'));
    }

    public function test_marcar_una_como_leida_baja_el_contador_y_no_toca_las_ajenas(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->avisar($a);
        $this->avisar($b);
        $idA = $a->notifications()->first()->id;
        $idB = $b->notifications()->first()->id;

        $this->actingAs($a)->postJson("/api/notificaciones/{$idA}/leida")->assertOk()->assertJsonPath('no_leidas', 0);
        $this->actingAs($a)->postJson("/api/notificaciones/{$idB}/leida")->assertNotFound();
        $this->assertNull($b->notifications()->first()->read_at);
    }

    public function test_leer_todas(): void
    {
        $a = User::factory()->create();
        $this->avisar($a);
        $this->avisar($a, 'Segundo motivo suficientemente largo.');

        $this->actingAs($a)->postJson('/api/notificaciones/leer-todas')->assertOk()->assertJsonPath('no_leidas', 0);
        $this->assertSame(0, $a->unreadNotifications()->count());
    }
}
