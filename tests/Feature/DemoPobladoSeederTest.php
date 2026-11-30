<?php

namespace Tests\Feature;

use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\CorteTaquilla;
use App\Models\DetalleVenta;
use App\Models\Evento;
use App\Models\Teatro;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoPobladoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** La demostración poblada solo añade datos, son coherentes entre sí y se ven en las pantallas del organizador. */
class DemoPobladoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->travelTo(now()->setTime(18, 0));
        $this->seed(DatabaseSeeder::class);
    }

    public function test_solo_anade_datos_y_es_repetible_sin_duplicar(): void
    {
        $base = [User::orderBy('id')->get(['id', 'correo', 'contrasena'])->toArray(), Evento::pluck('id')->all()];

        $this->seed(DemoPobladoSeeder::class);
        $tras = [User::count(), Venta::count(), CorteTaquilla::count()];
        $this->seed(DemoPobladoSeeder::class);

        $this->assertSame($tras, [User::count(), Venta::count(), CorteTaquilla::count()]);
        $this->assertEquals($base[0], User::whereIn('id', array_column($base[0], 'id'))->orderBy('id')->get(['id', 'correo', 'contrasena'])->toArray());
        $this->assertSame(0, Venta::whereIn('evento_id', $base[1])->count());
        Mail::assertNothingOutgoing();
        Mail::assertNothingQueued();
    }

    public function test_el_segundo_organizador_queda_poblado_y_coherente(): void
    {
        $this->seed(DemoPobladoSeeder::class);
        // El sembrador devuelve el reloj a la hora real; sin esto la prueba fallaba al ejecutarse antes de las 18:00 UTC.
        $this->travelTo(now()->setTime(18, 0));
        $org = User::where('correo', DemoPobladoSeeder::ORGANIZADOR)->firstOrFail();
        $recintos = Teatro::where('usuario_id', $org->id)->pluck('id');
        $eventos = Evento::whereIn('teatro_id', $recintos)->get();

        $this->assertCount(2, $recintos);
        $this->assertSame(
            ['Arena López Mateos' => 'Tlalnepantla', 'La Teatrería' => 'Ciudad de México'],
            Teatro::whereIn('id', $recintos)->orderBy('nombre')->pluck('ciudad', 'nombre')->all(),
        );
        $this->assertSame(['activo' => 5, 'finalizado' => 3], $eventos->countBy('estatus')->sortKeys()->all());
        $ventas = Venta::whereIn('evento_id', $eventos->pluck('id'));
        $this->assertGreaterThan(30, (clone $ventas)->where('estatus_pago', 'pagado')->whereNotNull('vendido_por_usuario_id')->count());
        $this->assertGreaterThan(30, (clone $ventas)->where('estatus_pago', 'pagado')->whereNull('vendido_por_usuario_id')->count());
        $this->assertGreaterThan(0, (clone $ventas)->where('estatus_pago', 'cancelado')->count());
        $this->assertSame(0, (clone $ventas)->where('estatus_pago', 'pendiente')->count(), 'nada que el programador intente cobrar o cancelar');
        $this->assertSame(0, (clone $ventas)->where('fecha_venta', '>', now())->count());

        // Cada butaca vendida corresponde a una línea de una venta pagada.
        $this->assertSame(
            DetalleVenta::whereIn('venta_id', (clone $ventas)->where('estatus_pago', 'pagado')->pluck('id'))->count(),
            AsientoEvento::whereIn('evento_id', $eventos->pluck('id'))->where('estado', 'vendido')->count(),
        );
        $this->assertGreaterThan(0, Acceso::where('estatus', 'validado')->count());
        $this->assertGreaterThan(5, CorteTaquilla::where('organizador_id', $org->id)->count());
        $this->assertGreaterThan(0, CorteTaquilla::where('diferencia', '!=', 0)->count());

        $this->actingAs($org)->getJson('/api/organizador/dashboard')->assertOk();
        $this->actingAs($org)->getJson('/api/organizador/cortes-taquilla')->assertOk()->assertJsonPath('historial.total', CorteTaquilla::count());
    }
}
