<?php

namespace Tests\Feature;

use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\BoletoEvento;
use App\Models\DetalleVenta;
use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use App\Models\User;
use App\Models\Venta;
use App\Models\ZonaEvento;
use App\Models\ZonaTeatro;
use App\Services\CompraService;
use App\Services\LayoutRecintoService;
use App\Services\SeatGeneratorService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Etapa final: el modelo heredado ya no existe y la integridad se defiende en la propia base de datos
 * (no solo en los controladores), y recintos y eventos se archivan en lugar de borrarse.
 */
class EsquemaContraidoTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    // ───────── Lo heredado desapareció ─────────

    public function test_las_tablas_y_columnas_del_modelo_heredado_ya_no_existen(): void
    {
        foreach (['zonas_teatro', 'boletos_evento'] as $tabla) {
            $this->assertFalse(Schema::hasTable($tabla), "La tabla {$tabla} debió eliminarse");
        }
        $columnas = [
            'asientos' => ['zona_teatro_id', 'teatro_id'],
            'detalles_venta' => ['boleto_evento_id'],
            'accesos' => ['boleto_evento_id'],
            'teatros' => ['filas_totales', 'asientos_por_fila', 'pasillos_slots', 'posicion_escenario'],
            'zonas_evento' => ['origen_zona_teatro_id'],
        ];
        foreach ($columnas as $tabla => $lista) {
            foreach ($lista as $col) {
                $this->assertFalse(Schema::hasColumn($tabla, $col), "{$tabla}.{$col} debió eliminarse");
            }
        }
        $this->assertFalse(class_exists(SeatGeneratorService::class));
        $this->assertFalse(class_exists(ZonaTeatro::class));
        $this->assertFalse(class_exists(BoletoEvento::class));
    }

    public function test_las_rutas_heredadas_ya_no_existen(): void
    {
        // Se inspecciona la tabla de rutas (la ruta comodín de la SPA haría ambiguo un test por HTTP).
        $rutas = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri());

        foreach ([
            'PUT api/organizador/teatros/{id}/layout',         // editor heredado con zonas por celda
            'POST api/organizador/teatros/{id}/zonas',         // zonas por rango de filas del recinto
            'DELETE api/organizador/zonas/{id}',
            'GET|HEAD api/organizador/eventos/{id}/precios',   // tarifas heredadas (boletos_evento)
            'POST api/organizador/eventos/{id}/precios',
        ] as $legado) {
            $this->assertFalse($rutas->contains($legado), "La ruta heredada «{$legado}» debió eliminarse");
        }

        // Y las que las sustituyen sí existen.
        foreach ([
            'PUT api/organizador/layouts/{id}', 'POST api/organizador/layouts/{id}/publicar',
            'POST api/organizador/eventos/{id}/zonas', 'PUT api/organizador/zonas-evento/{id}', 'POST api/organizador/eventos/{id}/publicar',
        ] as $vigente) {
            $this->assertTrue($rutas->contains($vigente), "Falta la ruta vigente «{$vigente}»");
        }
    }

    // ───────── Integridad en la base de datos ─────────

    public function test_un_evento_siempre_tiene_plano(): void
    {
        $r = $this->crearEventoVendible();

        $this->expectException(QueryException::class);
        Evento::create(['teatro_id' => $r['teatro']->id, 'titulo' => 'Sin plano', 'imagen_url' => 'x', 'categoria' => 'Otro', 'fecha_hora' => now()->addDay()]);
    }

    public function test_una_venta_siempre_tiene_evento_y_cada_linea_su_snapshot(): void
    {
        $r = $this->crearEventoVendible();
        $cliente = User::factory()->create();

        try {
            Venta::create(['usuario_id' => $cliente->id, 'monto_neto' => 1, 'total_comisiones' => 0, 'monto_total' => 1, 'estatus_pago' => 'pagado']);
            $this->fail('Una venta sin evento no debió insertarse');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $venta = Venta::create(['usuario_id' => $cliente->id, 'evento_id' => $r['evento']->id, 'monto_neto' => 1, 'total_comisiones' => 0, 'monto_total' => 1, 'estatus_pago' => 'pagado']);
        $this->expectException(QueryException::class);
        DetalleVenta::create(['venta_id' => $venta->id, 'evento_id' => $r['evento']->id, 'cantidad' => 1, 'subtotal' => 1]); // sin zona_nombre/precio/comisión
    }

    public function test_una_celda_siempre_pertenece_a_un_layout_con_posicion(): void
    {
        $this->expectException(QueryException::class);
        Asiento::create(['fila' => 'A', 'numero' => 1, 'codigo' => 'A1', 'slot_index' => 1, 'tipo' => 'asiento']); // sin layout ni posición
    }

    public function test_una_celda_del_layout_no_puede_duplicarse(): void
    {
        $r = $this->crearEventoVendible();
        $dup = Asiento::where('layout_id', $r['evento']->layout_id)->first()->replicate();
        $dup->numero = 99;
        $dup->codigo = 'X99';

        $this->expectException(QueryException::class);
        $dup->save(); // mismo (layout_id, fila_idx, col_idx)
    }

    public function test_no_se_puede_borrar_a_la_fuerza_un_evento_con_ventas(): void
    {
        $r = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        app(CompraService::class)->reservarAsientos($cliente, $r['evento']->id, [$r['asientoIds'][0]]);
        app(CompraService::class)->procesarCompra($cliente, $r['evento']->id, [$r['asientoIds'][0]]);

        $this->expectException(QueryException::class);
        $r['evento']->forceDelete(); // ventas.evento_id es restrictOnDelete: el histórico financiero no se cascadea
    }

    public function test_el_nombre_de_zona_es_unico_por_evento(): void
    {
        $r = $this->crearEventoVendible();

        $this->expectException(QueryException::class);
        ZonaEvento::create(['evento_id' => $r['evento']->id, 'nombre' => 'General', 'precio_base' => 10]); // ya existe «General»
    }

    // ───────── SoftDeletes ─────────

    public function test_borrar_un_evento_sin_ventas_lo_archiva_y_lo_saca_del_catalogo_y_del_panel(): void
    {
        $r = $this->crearEventoVendible();
        $this->getJson('/api/eventos')->assertJsonFragment(['id' => $r['evento']->id]);

        $this->actingAs($r['organizador'])->deleteJson("/api/organizador/eventos/{$r['evento']->id}")->assertOk();

        $this->assertSoftDeleted('eventos', ['id' => $r['evento']->id]);
        $this->assertNotNull(Evento::withTrashed()->find($r['evento']->id)); // el registro y su inventario se conservan
        $this->assertSame(6, AsientoEvento::where('evento_id', $r['evento']->id)->count());
        $this->assertNull(collect($this->getJson('/api/eventos')->json())->firstWhere('id', $r['evento']->id));
        $this->assertNull(collect($this->actingAs($r['organizador'])->getJson('/api/organizador/eventos')->json())->firstWhere('id', $r['evento']->id));
        $this->getJson("/api/eventos/{$r['evento']->id}/mapa")->assertNotFound();
    }

    public function test_un_evento_con_butacas_reservadas_o_vendidas_no_se_puede_archivar(): void
    {
        $r = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        app(CompraService::class)->reservarAsientos($cliente, $r['evento']->id, [$r['asientoIds'][0]]);

        $this->actingAs($r['organizador'])->deleteJson("/api/organizador/eventos/{$r['evento']->id}")->assertStatus(409);
        $this->assertNull(Evento::find($r['evento']->id)->deleted_at);
    }

    public function test_la_venta_historica_conserva_su_evento_aunque_este_archivado(): void
    {
        $r = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        $compra = app(CompraService::class);
        $compra->reservarAsientos($cliente, $r['evento']->id, [$r['asientoIds'][0]]);
        $venta = $compra->procesarCompra($cliente, $r['evento']->id, [$r['asientoIds'][0]]);
        $compra->cancelarVentaPendiente($venta); // libera la butaca: ya se puede archivar el evento
        $r['evento']->delete();

        $this->assertSame($r['evento']->id, $venta->fresh()->evento->id); // withTrashed en la relación
    }

    public function test_un_recinto_con_eventos_no_se_elimina_y_uno_sin_eventos_se_archiva_con_su_plano(): void
    {
        $r = $this->crearEventoVendible();
        $this->actingAs($r['organizador'])->deleteJson("/api/organizador/teatros/{$r['teatro']->id}")->assertStatus(409);

        $libre = Teatro::create(['usuario_id' => $r['organizador']->id, 'nombre' => 'Foro Libre', 'ubicacion' => 'CDMX', 'capacidad_total' => 50]);
        app(LayoutRecintoService::class)->crearInicial($libre, ['tipo' => 'frontal', 'filas' => 2, 'asientos_por_fila' => 4]);

        $this->actingAs($r['organizador'])->deleteJson("/api/organizador/teatros/{$libre->id}")->assertOk();

        $this->assertSoftDeleted('teatros', ['id' => $libre->id]);
        $this->assertSame(1, LayoutRecinto::where('teatro_id', $libre->id)->count()); // el plano se conserva
        $this->assertNull(collect($this->actingAs($r['organizador'])->getJson('/api/organizador/teatros')->json())->firstWhere('id', $libre->id));
    }
}
