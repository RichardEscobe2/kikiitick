<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AclaracionRecibidaNotification;
use App\Notifications\CambioExpedienteNotification;
use App\Notifications\CambioExpedienteResueltoNotification;
use App\Notifications\CotizacionAceptadaNotification;
use App\Notifications\CotizacionListaNotification;
use App\Notifications\DocumentoRechazadoNotification;
use App\Notifications\DocumentoResubidoNotification;
use App\Notifications\NotificacionSolicitud;
use App\Notifications\SolicitudRechazadaNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Las notificaciones B2B viajan por la cola: deben sobrevivir a serialize()/unserialize(). En PHP 8.3 una propiedad
 * `readonly` declarada en la clase base no se puede restaurar desde la subclase (en PHP ≥ 8.4 sí: probar en 8.3).
 */
class NotificacionesEnColaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string,array{class-string<NotificacionSolicitud>, list<int|string>}> */
    public static function notificaciones(): array
    {
        return [
            'cotización lista' => [CotizacionListaNotification::class, [7, '$32,480.00', '12 de diciembre']],
            'cotización aceptada' => [CotizacionAceptadaNotification::class, [7, 'Ana']],
            'documento rechazado' => [DocumentoRechazadoNotification::class, [7, 'acta constitutiva', 'Ilegible']],
            'documento resubido' => [DocumentoResubidoNotification::class, [7, 'Ana', 'acta constitutiva']],
            'aclaración' => [AclaracionRecibidaNotification::class, [7, 'Ana', '¿Incluye IVA?', '/mis-solicitudes/7']],
            'cambio de expediente' => [CambioExpedienteNotification::class, [7, 'Ana']],
            'cambio resuelto' => [CambioExpedienteResueltoNotification::class, [7, false, 'Documento ilegible']],
            'solicitud rechazada' => [SolicitudRechazadaNotification::class, [7, 'Documentos ilegibles']],
        ];
    }

    #[DataProvider('notificaciones')]
    public function test_sobrevive_a_serializar_y_restaurar(string $clase, array $argumentos): void
    {
        $original = new $clase(...$argumentos);

        $restaurada = unserialize(serialize($original));

        $this->assertInstanceOf($clase, $restaurada);
        $this->assertSame($original->toArray(new User), $restaurada->toArray(new User));
        $this->assertSame(7, $restaurada->toArray(new User)['solicitud_id']);
    }

    public function test_la_lista_cubre_todas_las_notificaciones_de_solicitud(): void
    {
        $enDisco = collect(glob(app_path('Notifications/*.php')))->map(fn ($f) => 'App\\Notifications\\'.basename($f, '.php'))
            ->filter(fn ($c) => is_subclass_of($c, NotificacionSolicitud::class))->sort()->values()->all();

        $this->assertSame($enDisco, collect(self::notificaciones())->pluck(0)->sort()->values()->all());
    }

    public function test_el_worker_de_la_cola_de_base_de_datos_la_entrega_sin_trabajos_fallidos(): void
    {
        config(['queue.default' => 'database']);
        $usuario = User::factory()->create();

        $usuario->notify(new CotizacionListaNotification(7, '$32,480.00', '12 de diciembre'));
        $this->assertSame(2, DB::table('jobs')->count(), 'un trabajo por canal: correo y campana');
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 1]);

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, $usuario->notifications()->count());
    }
}
