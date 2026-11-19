<?php

namespace Tests\Feature;

use App\Models\Asiento;
use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Layouts versionados del recinto: generación inicial materializada, edición en sitio mientras
 * nadie lo use, inmutabilidad una vez que un evento lo fija, y nuevas versiones por clonado.
 */
class LayoutsVersionadosTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Un organizador ya no crea recintos por su cuenta (modelo SaaS: los recibe al aprobarse una solicitud),
     * así que el alta pasa por el endpoint como admin y el recinto se asigna al organizador de la prueba.
     */
    private function crearRecinto(User $org, array $extra = []): array
    {
        $admin = User::factory()->admin()->create();
        $res = $this->actingAs($admin)->postJson('/api/organizador/teatros', array_merge([
            'nombre' => 'Foro Prueba', 'ubicacion' => 'CDMX', 'capacidad_total' => 300,
            'filas_totales' => 5, 'asientos_por_fila' => 10, 'pasillos_slots' => [],
            'posicion_escenario' => 'arriba',
        ], $extra));

        $teatro = Teatro::latest('id')->first();
        $teatro?->update(['usuario_id' => $org->id]);

        return [$res, $teatro?->fresh()];
    }

    private function evento(Teatro $teatro, ?int $layoutId = null): Evento
    {
        return Evento::create([
            'teatro_id' => $teatro->id, 'layout_id' => $layoutId ?? $teatro->layout_activo_id, 'titulo' => 'X',
            'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDay(), 'estatus' => 'borrador',
        ]);
    }

    // ---------- Creación inicial: el layout nace materializado (bug del editor en rojo / sin escenario) ----------

    public function test_crear_recinto_frontal_materializa_escenario_pasillos_y_asientos_sin_zonas(): void
    {
        $org = User::factory()->organizador()->create();
        [$res, $teatro] = $this->crearRecinto($org, ['filas_totales' => 4, 'asientos_por_fila' => 8, 'pasillos_slots' => [4]]);

        $res->assertCreated();
        $layout = LayoutRecinto::findOrFail($teatro->layout_activo_id);
        $this->assertSame(['frontal', 'publicado', 1, 5, 9], [$layout->tipo_escenario, $layout->estado, $layout->version, $layout->filas, $layout->columnas]);

        $porTipo = Asiento::where('layout_id', $layout->id)->selectRaw('tipo, COUNT(*) n')->groupBy('tipo')->pluck('n', 'tipo');
        $this->assertSame(32, (int) $porTipo['asiento']);     // 4 x 8
        $this->assertSame(4, (int) $porTipo['pasillo']);      // 1 columna x 4 filas
        $this->assertGreaterThan(0, (int) $porTipo['escenario']);
        $this->assertFalse(Schema::hasColumn('asientos', 'zona_teatro_id')); // el recinto no conoce zonas
    }

    public function test_crear_recinto_arena_360_materializa_bloque_central_de_escenario(): void
    {
        $org = User::factory()->organizador()->create();
        [$res, $teatro] = $this->crearRecinto($org, ['filas_totales' => 9, 'asientos_por_fila' => 12, 'posicion_escenario' => 'centro']);

        $res->assertCreated();
        $layout = LayoutRecinto::findOrFail($teatro->layout_activo_id);
        $this->assertSame(['centro', 9, 12], [$layout->tipo_escenario, $layout->filas, $layout->columnas]);
        $this->assertSame(12, Asiento::where('layout_id', $layout->id)->where('tipo', 'escenario')->count());
        $this->assertSame(96, Asiento::where('layout_id', $layout->id)->where('tipo', 'asiento')->count());
        // Centro de la rejilla = escenario.
        $this->assertSame('escenario', Asiento::where('layout_id', $layout->id)->where('fila_idx', 4)->where('col_idx', 6)->value('tipo'));
    }

    public function test_el_editor_recibe_el_layout_listo_con_codigos_por_fila_con_asientos(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org, ['filas_totales' => 2, 'asientos_por_fila' => 3]);

        $res = $this->actingAs($org)->getJson("/api/organizador/layouts/{$teatro->layout_activo_id}")->assertOk();

        $res->assertJsonPath('layout.estado', 'publicado')->assertJsonPath('layout.editable', true)->assertJsonPath('layout.congelado', false);
        $celdas = collect($res->json('celdas'));
        $this->assertSame(['A1', 'A2', 'A3'], $celdas->where('fila', 1)->pluck('codigo')->all()); // la fila de escenario no consume letra
        $this->assertSame(['B1', 'B2', 'B3'], $celdas->where('fila', 2)->pluck('codigo')->all());
    }

    public function test_crear_recinto_rechaza_arena_con_dimensiones_invalidas(): void
    {
        $org = User::factory()->organizador()->create();
        [$res] = $this->crearRecinto($org, ['filas_totales' => 2, 'asientos_por_fila' => 10, 'posicion_escenario' => 'centro']);

        $res->assertStatus(422);
        $this->assertSame(0, Teatro::count()); // no deja un recinto a medias
    }

    public function test_previsualizar_devuelve_celdas_sin_persistir(): void
    {
        $org = User::factory()->organizador()->create();

        $res = $this->actingAs($org)->postJson('/api/organizador/layouts/previsualizar', [
            'tipo_escenario' => 'centro', 'filas' => 9, 'asientos_por_fila' => 12, 'pasillos_slots' => [],
        ])->assertOk();

        $this->assertCount(108, $res->json('celdas'));
        $this->assertSame(0, LayoutRecinto::count());
    }

    // ---------- Edición, inmutabilidad y versiones ----------

    private function payloadMinimo(int $filas = 3, int $cols = 4): array
    {
        $celdas = [];
        for ($f = 0; $f < $filas; $f++) {
            for ($c = 0; $c < $cols; $c++) {
                $celdas[] = ['fila' => $f, 'columna' => $c, 'tipo' => $f === 0 ? 'escenario' : 'asiento'];
            }
        }

        return ['filas' => $filas, 'columnas' => $cols, 'tipo_escenario' => 'frontal', 'celdas' => $celdas];
    }

    public function test_edita_en_sitio_un_layout_sin_eventos_y_sincroniza_el_recinto(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);
        $id = $teatro->layout_activo_id;

        $this->actingAs($org)->putJson("/api/organizador/layouts/{$id}", $this->payloadMinimo())->assertOk();

        $this->assertSame(12, Asiento::where('layout_id', $id)->count());
        $this->assertSame(8, Asiento::where('layout_id', $id)->where('tipo', 'asiento')->count());
        $this->assertSame([3, 4], [LayoutRecinto::find($id)->filas, LayoutRecinto::find($id)->columnas]);
    }

    public function test_un_layout_fijado_por_un_evento_es_inmutable(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);
        $this->evento($teatro);
        $antes = Asiento::where('layout_id', $teatro->layout_activo_id)->count();

        $this->actingAs($org)->putJson("/api/organizador/layouts/{$teatro->layout_activo_id}", $this->payloadMinimo())
            ->assertStatus(409);

        $this->assertSame($antes, Asiento::where('layout_id', $teatro->layout_activo_id)->count());
        $this->actingAs($org)->getJson("/api/organizador/layouts/{$teatro->layout_activo_id}")
            ->assertJsonPath('layout.congelado', true)->assertJsonPath('layout.editable', false);
    }

    public function test_clonar_crea_version_borrador_editable_y_publicarla_archiva_la_anterior_sin_tocar_eventos(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);
        $v1 = $teatro->layout_activo_id;
        $evento = $this->evento($teatro);
        $asientosV1 = Asiento::where('layout_id', $v1)->count();

        $r = $this->actingAs($org)->postJson("/api/organizador/teatros/{$teatro->id}/layouts", ['modo' => 'clonar', 'layout_origen_id' => $v1])
            ->assertCreated();
        $v2 = $r->json('layout.id');
        $r->assertJsonPath('layout.version', 2)->assertJsonPath('layout.estado', 'borrador')->assertJsonPath('layout.editable', true);
        $this->assertSame($asientosV1, Asiento::where('layout_id', $v2)->count()); // mismas filas/números sin chocar con la v1

        $this->actingAs($org)->putJson("/api/organizador/layouts/{$v2}", $this->payloadMinimo())->assertOk();
        $this->actingAs($org)->postJson("/api/organizador/layouts/{$v2}/publicar")->assertOk()->assertJsonPath('layout.estado', 'publicado');

        $this->assertSame($v2, $teatro->fresh()->layout_activo_id);
        $this->assertSame('archivado', LayoutRecinto::find($v1)->estado);
        $this->assertSame($asientosV1, Asiento::where('layout_id', $v1)->count()); // la v1 y su histórico, intactos
        $this->assertSame($v1, $evento->fresh()->layout_id);                        // el evento conserva su versión
    }

    public function test_generar_una_version_nueva_desde_parametros_nace_en_borrador(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);

        $this->actingAs($org)->postJson("/api/organizador/teatros/{$teatro->id}/layouts", [
            'modo' => 'generar', 'tipo_escenario' => 'centro', 'filas' => 9, 'asientos_por_fila' => 12, 'pasillos_slots' => [],
        ])->assertCreated()->assertJsonPath('layout.tipo_escenario', 'centro')->assertJsonPath('layout.estado', 'borrador');

        $this->assertSame(2, LayoutRecinto::where('teatro_id', $teatro->id)->count());
    }

    public function test_un_layout_archivado_o_publicado_y_ya_publicado_no_se_vuelve_a_publicar(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);

        $this->actingAs($org)->postJson("/api/organizador/layouts/{$teatro->layout_activo_id}/publicar")->assertStatus(409);
    }

    public function test_lista_las_versiones_con_su_uso(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);
        $this->evento($teatro);

        $this->actingAs($org)->getJson("/api/organizador/teatros/{$teatro->id}/layouts")->assertOk()
            ->assertJsonPath('layouts.0.version', 1)->assertJsonPath('layouts.0.eventos_count', 1)->assertJsonPath('layouts.0.activo', true);
    }

    // ---------- Listados ligeros para la UI ----------

    public function test_el_listado_de_recintos_es_ligero_y_resume_el_plano_activo(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org, ['filas_totales' => 9, 'asientos_por_fila' => 12, 'posicion_escenario' => 'centro']);
        $this->evento($teatro);

        $res = $this->actingAs($org)->getJson('/api/organizador/teatros')->assertOk();

        $res->assertJsonPath('0.nombre', 'Foro Prueba')
            ->assertJsonPath('0.layout_activo.tipo_escenario', 'centro')
            ->assertJsonPath('0.layout_activo.estado', 'publicado')
            ->assertJsonPath('0.butacas', 96)
            ->assertJsonPath('0.eventos_count', 1);
        $this->assertArrayNotHasKey('asientos', $res->json('0'));  // el plano completo se pide aparte
        $this->assertArrayNotHasKey('zonas', $res->json('0'));     // el recinto ya no tiene zonas
    }

    // ---------- Reglas de validación ----------

    public function test_rechaza_layouts_invalidos_con_422(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);
        $teatro->update(['capacidad_total' => 10]); // aforo reducido después de crear el plano
        $url = "/api/organizador/layouts/{$teatro->layout_activo_id}";

        $sinEscenario = $this->payloadMinimo();
        foreach ($sinEscenario['celdas'] as &$c) {
            if ($c['tipo'] === 'escenario') {
                $c['tipo'] = 'vacio';
            }
        }
        $this->actingAs($org)->putJson($url, $sinEscenario)->assertStatus(422)->assertJsonValidationErrors('celdas');

        $sinAsientos = $this->payloadMinimo();
        foreach ($sinAsientos['celdas'] as &$c) {
            if ($c['tipo'] === 'asiento') {
                $c['tipo'] = 'vacio';
            }
        }
        $this->actingAs($org)->putJson($url, $sinAsientos)->assertStatus(422)->assertJsonValidationErrors('celdas');

        $this->actingAs($org)->putJson($url, $this->payloadMinimo(4, 6))->assertStatus(422)->assertJsonValidationErrors('celdas'); // 18 > aforo 10

        $incompleto = $this->payloadMinimo();
        array_pop($incompleto['celdas']);
        $this->actingAs($org)->putJson($url, $incompleto)->assertStatus(422);

        $this->actingAs($org)->putJson($url, array_merge($this->payloadMinimo(), ['tipo_escenario' => 'circular']))->assertStatus(422);
    }

    public function test_no_acepta_zonas_en_el_layout_fisico(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);
        $p = $this->payloadMinimo();
        foreach ($p['celdas'] as &$c) {
            $c['zona_teatro_id'] = 99;
            $c['precio'] = 500;
        } // se ignora: el recinto no tiene zonas ni precios

        $this->actingAs($org)->putJson("/api/organizador/layouts/{$teatro->layout_activo_id}", $p)->assertOk();
        // El plano que devuelve la API es solo estructura: ningún campo de zona ni de precio.
        $celda = $this->actingAs($org)->getJson("/api/organizador/layouts/{$teatro->layout_activo_id}")->json('celdas.0');
        $this->assertSame(['codigo', 'columna', 'fila', 'id', 'tipo'], collect(array_keys($celda))->sort()->values()->all());
    }

    // ---------- Permisos ----------

    public function test_permisos_dueno_admin_ajeno_y_cliente(): void
    {
        $org = User::factory()->organizador()->create();
        [, $teatro] = $this->crearRecinto($org);
        $url = "/api/organizador/layouts/{$teatro->layout_activo_id}";

        $this->actingAs(User::factory()->organizador()->create())->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->getJson($url)->assertOk();
        $this->actingAs(User::factory()->organizador()->create())->putJson($url, $this->payloadMinimo())->assertForbidden();
        $this->actingAs(User::factory()->organizador()->create())->postJson("/api/organizador/teatros/{$teatro->id}/layouts", ['modo' => 'clonar', 'layout_origen_id' => $teatro->layout_activo_id])->assertForbidden();
    }
}
