<?php

namespace Tests\Feature\Security;

use App\Mail\CodigoVerificacionMail;
use App\Mail\ConfirmacionCompraMail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** M-06 · ningún correo se envía dentro de la petición; el que lleva un código viaja cifrado en la cola. */
class CorreoEnColaTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_codigo_sale_por_la_cola_urgente_y_cifrado(): void
    {
        Queue::fake();

        $this->postJson('/api/registro', ['nombre' => 'Ana Prueba', 'correo' => 'ana@example.com', 'contrasena' => 'ClaveSegura#2026', 'contrasena_confirmation' => 'ClaveSegura#2026', 'acepta_terminos' => true])->assertCreated();

        Queue::assertPushedOn('urgente', SendQueuedMailable::class, fn (SendQueuedMailable $t) => $t->mailable instanceof CodigoVerificacionMail && $t->shouldBeEncrypted);
        $this->assertInstanceOf(ShouldBeEncrypted::class, new CodigoVerificacionMail('123456'));
        $this->assertContains(ShouldQueue::class, class_implements(ConfirmacionCompraMail::class));
    }
}
