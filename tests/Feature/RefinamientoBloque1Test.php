<?php

namespace Tests\Feature;

use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\Taquilla;
use App\Models\Teatro;
use App\Models\User;
use App\Services\LayoutRecintoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/**
 * Refinamiento UI · Paso 0 y Bloque 1: columnas nuevas (BD-01..06, 10), retiro de lo redundante (BD-R01/03/04/06/08),
 * renombre de la comisión (BD-R07) y API pública con lista blanca (`EventoPublicoResource`).
 */
class RefinamientoBloque1Test extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, RefreshDatabase;

    // ───────── Esquema ─────────

    public function test_el_esquema_tiene_las_columnas_aprobadas(): void
    {
        foreach ([
            'teatros' => ['ciudad', 'telefono', 'capacidad_total'], 'solicitud_recintos' => ['ciudad'],
            'eventos' => ['subtitulo', 'duracion_minutos', 'clasificacion', 'imagen_url', 'comision_por_boleto'],
            'taquillas' => ['ubicacion'],
        ] as $tabla => $columnas) {
            foreach ($columnas as $c) {
                $this->assertTrue(Schema::hasColumn($tabla, $c), "$tabla.$c debe existir");
            }
        }
    }

    public function test_el_esquema_ya_no_tiene_lo_retirado(): void
    {
        $this->assertFalse(Schema::hasColumn('eventos', 'comision_fija_empresa'));
        $this->assertFalse(Schema::hasColumn('usuarios', 'rfc'));
        $this->assertFalse(Schema::hasColumn('ventas', 'vendedor_id'));
        foreach (['recinto_nombre', 'recinto_direccion', 'recinto_capacidad', 'contrato_url'] as $c) {
            $this->assertFalse(Schema::hasColumn('solicitudes_organizador', $c), $c);
        }
        $this->assertFalse(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('usuarios'));
    }

    // ───────── API pública ─────────

    public function test_la_cartelera_publica_expone_solo_campos_publicos(): void
    {
        $r = $this->crearEventoVendible(precio: 300, comision: 12);
        $r['teatro']->update(['ciudad' => 'Texcoco']);
        $r['evento']->update(['subtitulo' => 'Gira 2026', 'duracion_minutos' => 140, 'clasificacion' => '+8']);
        $r['zona']->replicate()->fill(['nombre' => 'VIP', 'precio_base' => 900])->save();

        $fila = $this->getJson('/api/eventos')->assertOk()->json('0');

        $this->assertEquals(['Gira 2026', 140, '+8', 'Texcoco', 300.0, 900.0], [
            $fila['subtitulo'], $fila['duracion_minutos'], $fila['clasificacion'], $fila['teatro_ciudad'], $fila['precio_desde'], $fila['precio_hasta'],
        ]);
        $this->assertSame(6, $fila['butacas_totales']);
        $this->assertSame(6, $fila['butacas_disponibles']);
        foreach (['comision_por_boleto', 'comision_fija_empresa', 'layout_id', 'estatus', 'created_at', 'updated_at', 'deleted_at'] as $interna) {
            $this->assertArrayNotHasKey($interna, $fila);
        }
        foreach (['id', 'titulo', 'categoria', 'imagen_url', 'fecha_hora', 'teatro_id', 'teatro_nombre', 'teatro_ubicacion', 'max_boletos_por_orden'] as $campo) {
            $this->assertArrayHasKey($campo, $fila);
        }
    }

    public function test_la_ficha_publica_de_un_evento_activo_y_404_para_borrador_o_inexistente(): void
    {
        $r = $this->crearEventoVendible();

        $this->getJson("/api/eventos/{$r['evento']->id}")->assertOk()
            ->assertJsonPath('titulo', 'Evento Compra')->assertJsonMissingPath('comision_por_boleto');

        $r['evento']->update(['estatus' => 'borrador']);
        $this->getJson("/api/eventos/{$r['evento']->id}")->assertNotFound();
        $this->getJson('/api/eventos/999999')->assertNotFound();
    }

    public function test_las_butacas_vendidas_no_cuentan_como_disponibles(): void
    {
        $r = $this->crearEventoVendible();
        AsientoEvento::where('evento_id', $r['evento']->id)->limit(2)->update(['estado' => 'vendido']);

        $fila = $this->getJson('/api/eventos')->json('0');
        $this->assertSame([6, 4], [$fila['butacas_totales'], $fila['butacas_disponibles']]);
    }

    public function test_el_mapa_del_evento_trae_los_datos_de_la_ficha(): void
    {
        $r = $this->crearEventoVendible(comision: 12);
        $r['teatro']->update(['ciudad' => 'CDMX', 'telefono' => '55 1234 5678']);
        $r['evento']->update(['subtitulo' => 'Sub', 'duracion_minutos' => 90, 'clasificacion' => 'Público general']);

        $this->getJson("/api/eventos/{$r['evento']->id}/mapa")->assertOk()
            ->assertJsonPath('evento.subtitulo', 'Sub')->assertJsonPath('evento.duracion_minutos', 90)
            ->assertJsonPath('evento.clasificacion', 'Público general')->assertJsonPath('evento.comision_por_boleto', 12)
            ->assertJsonPath('teatro.ciudad', 'CDMX')->assertJsonPath('teatro.telefono', '55 1234 5678');
    }

    public function test_el_catalogo_sirve_las_clasificaciones(): void
    {
        $this->getJson('/api/catalogos')->assertOk()->assertJsonPath('clasificaciones.0', 'Público general');
    }

    // ───────── Escritura de los datos nuevos ─────────

    public function test_el_organizador_guarda_subtitulo_duracion_y_clasificacion_y_se_validan(): void
    {
        $org = User::factory()->organizador()->conSuscripcion(12)->create();
        $t = Teatro::create(['usuario_id' => $org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 12]);
        app(LayoutRecintoService::class)->crearInicial($t, ['tipo' => 'frontal', 'filas' => 3, 'asientos_por_fila' => 4]);
        $base = ['teatro_id' => $t->id, 'titulo' => 'Torneo', 'categoria' => 'Deportes', 'fecha_hora' => now()->addDays(10)->toDateTimeString()];

        $id = $this->actingAs($org)->postJson('/api/organizador/eventos', $base + ['subtitulo' => 'Noche de campeones', 'duracion_minutos' => 150, 'clasificacion' => '+12'])
            ->assertCreated()->json('evento.id');
        $e = Evento::findOrFail($id);
        $this->assertSame(['Noche de campeones', 150, '+12'], [$e->subtitulo, $e->duracion_minutos, $e->clasificacion]);

        $this->actingAs($org)->postJson('/api/organizador/eventos', $base + ['clasificacion' => 'X', 'duracion_minutos' => 0, 'subtitulo' => str_repeat('a', 161)])
            ->assertStatus(422)->assertJsonValidationErrors(['clasificacion', 'duracion_minutos', 'subtitulo']);
    }

    public function test_el_recinto_guarda_ciudad_y_telefono_al_editarse(): void
    {
        $org = User::factory()->organizador()->create();
        $t = Teatro::create(['usuario_id' => $org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 12]);

        $this->actingAs($org)->putJson("/api/organizador/teatros/{$t->id}", ['nombre' => 'Foro', 'ubicacion' => 'Av 1', 'ciudad' => 'Puebla', 'telefono' => '222 123 4567'])->assertOk();
        $t->refresh();
        $this->assertSame(['Puebla', '222 123 4567'], [$t->ciudad, $t->telefono]);

        $this->actingAs($org)->putJson("/api/organizador/teatros/{$t->id}", ['nombre' => 'Foro', 'ubicacion' => 'Av 1', 'telefono' => 'llamame'])
            ->assertStatus(422)->assertJsonValidationErrors('telefono');
    }

    public function test_la_taquilla_guarda_su_ubicacion(): void
    {
        $org = User::factory()->organizador()->create();
        $t = Teatro::create(['usuario_id' => $org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 12]);

        $id = $this->actingAs($org)->postJson('/api/organizador/taquillas', ['teatro_id' => $t->id, 'nombre' => 'Principal', 'ubicacion' => 'Puerta Norte'])->assertCreated()->json('id');
        $this->assertSame('Puerta Norte', Taquilla::findOrFail($id)->ubicacion);

        $this->actingAs($org)->putJson("/api/organizador/taquillas/{$id}", ['ubicacion' => 'Acceso B'])->assertOk();
        $this->assertSame('Acceso B', Taquilla::findOrFail($id)->ubicacion);
    }

    public function test_la_ciudad_de_la_solicitud_pasa_al_recinto_al_aprobar(): void
    {
        $admin = User::factory()->admin()->create();
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [1000]);
        $recinto = $s->recintos->first();
        $recinto->update(['ciudad' => 'Nezahualcóyotl']);

        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/aprobar", ['recintos_aprobados' => [$recinto->id]])->assertOk();

        $this->assertSame('Nezahualcóyotl', Teatro::where('usuario_id', $cliente->id)->firstOrFail()->ciudad);
    }
}
