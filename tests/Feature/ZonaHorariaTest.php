<?php

namespace Tests\Feature;

use App\Models\Taquilla;
use App\Models\User;
use App\Services\CompraService;
use App\Services\SuscripcionService;
use App\Support\Negocio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** B-09 · los instantes se guardan en UTC; los días y las horas son los del negocio (America/Mexico_City, UTC−6). */
class ZonaHorariaTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    public function test_una_venta_de_la_noche_cae_en_el_corte_de_ese_dia(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 01:30:00', 'UTC'));   // 9 de diciembre, 19:30 en el negocio
        $r = $this->crearEventoVendible();
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);
        $cajero = User::factory()->create(['rol' => 'vendedor', 'organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        app(CompraService::class)->comprarEnTaquilla($cajero, $r['evento']->id, [$r['asientoIds'][0]], 'efectivo');

        $hoy = $this->actingAs($cajero)->getJson('/api/pos/mis-ventas-hoy')->assertOk();
        $hoy->assertJsonPath('fecha', '2026-12-09')->assertJsonPath('ordenes', 1)->assertJsonPath('ventas.0.hora', '19:30');

        $org = $r['organizador'];
        $this->actingAs($org)->getJson('/api/organizador/cortes-taquilla?fecha=2026-12-09')->assertOk()->assertJsonPath('dia.totales.ventas', 1);
        $this->actingAs($org)->getJson('/api/organizador/dashboard?desde=2026-12-09&hasta=2026-12-09')->assertJsonPath('financieros.ordenes', 1)->assertJsonPath('filtros.hasta', '2026-12-09');
        // En UTC ya es día 10, pero para el negocio ese corte todavía no existe.
        $this->actingAs($org)->getJson('/api/organizador/cortes-taquilla?fecha=2026-12-10')->assertStatus(422);
    }

    public function test_la_funcion_viaja_con_su_desfase_y_se_guarda_la_hora_local(): void
    {
        $r = $this->crearEventoVendible();
        $r['evento']->update(['fecha_hora' => '2030-12-05T20:00']);
        $this->assertDatabaseHas('eventos', ['id' => $r['evento']->id, 'fecha_hora' => '2030-12-05 20:00:00']);

        $this->getJson('/api/eventos')->assertJsonPath('0.fecha_hora', '2030-12-05T20:00:00-06:00');
        $this->getJson("/api/eventos/{$r['evento']->id}/mapa")->assertJsonPath('evento.fecha_hora', '2030-12-05T20:00:00-06:00');

        // Reenviar lo recibido (editar sin tocar la hora) no la desplaza; un instante en UTC se convierte.
        $r['evento']->update(['fecha_hora' => '2030-12-05T20:00:00-06:00']);
        $this->assertDatabaseHas('eventos', ['fecha_hora' => '2030-12-05 20:00:00']);
        $r['evento']->update(['fecha_hora' => '2030-12-06T03:00:00Z']);
        $this->assertDatabaseHas('eventos', ['fecha_hora' => '2030-12-05 21:00:00']);
    }

    public function test_la_suscripcion_vence_al_terminar_el_dia_del_negocio(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 05:00:00', 'UTC'));   // todavía 9 de diciembre, 23:00
        $org = User::factory()->organizador()->create();
        $s = $this->suscripcionVigente($org);
        $s->update(['vigente_desde' => '2026-01-01', 'vigente_hasta' => '2026-12-09']);

        $this->assertSame('2026-12-09', Negocio::hoy()->toDateString());
        $this->assertNotNull(app(SuscripcionService::class)->vigenteDe($org));
        $this->travel(2)->hours();
        $this->assertNull(app(SuscripcionService::class)->vigenteDe($org));
    }
}
