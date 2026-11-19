<?php

namespace Tests\Feature;

use App\Models\AuditoriaEvento;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/** AuditoriaService escribe en `auditoria_eventos` (y espeja al canal de archivo); GET /api/admin/auditoria la consulta. */
class AuditoriaEstructuradaTest extends TestCase
{
    use RefreshDatabase, CreaEventosModeloNuevo;

    private function evento(string $cat, string $nivel = 'INFO', ?User $u = null, string $cuando = 'now', array $extra = []): AuditoriaEvento
    {
        return AuditoriaEvento::create(array_merge([
            'ocurrido_en' => $cuando === 'now' ? now() : $cuando, 'nivel' => $nivel, 'categoria' => $cat, 'accion' => "Evento {$cat}",
            'usuario_id' => $u?->id, 'ip' => '10.0.0.1',
        ], $extra));
    }

    // ───────── AuditoriaService ─────────

    public function test_registrar_guarda_la_fila_deriva_categoria_y_usuario_del_contexto(): void
    {
        $u = User::factory()->create();

        $e = app(AuditoriaService::class)->registrar('AUDITORIA_VENTA_POS', 'Venta en taquilla realizada', [
            'vendedor_usuario_id' => $u->id, 'ip' => '189.1.1.1', 'venta_id' => 77,
        ], 'INFO', entidadTipo: 'venta', entidadId: 77);

        $e = $e->fresh();
        $this->assertSame('venta_pos', $e->categoria);
        $this->assertSame('Venta en taquilla realizada', $e->accion);
        $this->assertSame($u->id, $e->usuario_id);
        $this->assertSame('189.1.1.1', $e->ip);
        $this->assertSame('venta', $e->entidad_tipo);
        $this->assertSame(77, $e->entidad_id);
        $this->assertSame(77, $e->contexto['venta_id']);
    }

    public function test_registrar_espeja_al_canal_de_archivo_con_el_mismo_formato_de_siempre(): void
    {
        Log::shouldReceive('channel')->with('auditoria')->once()->andReturnSelf();
        Log::shouldReceive('warning')->once()->with('AUDITORIA_SEGURIDAD: Intento no autorizado', ['motivo' => 'x']);

        app(AuditoriaService::class)->registrar('AUDITORIA_SEGURIDAD', 'Intento no autorizado', ['motivo' => 'x'], 'WARN');

        $this->assertSame('WARN', AuditoriaEvento::firstOrFail()->nivel);
        $this->assertSame('seguridad', AuditoriaEvento::firstOrFail()->categoria);
    }

    public function test_un_tag_desconocido_cae_en_la_categoria_otro(): void
    {
        $e = app(AuditoriaService::class)->registrar('AUDITORIA_NUEVA_COSA', 'algo');
        $this->assertSame('otro', $e->categoria);
    }

    // ───────── Emisores migrados ─────────

    public function test_login_exitoso_y_fallido_quedan_en_la_tabla(): void
    {
        $u = User::factory()->create(['correo' => 'a@b.com', 'contrasena' => 'secreta123']);

        $this->postJson('/api/login', ['correo' => 'a@b.com', 'contrasena' => 'mala'])->assertStatus(401);
        $this->postJson('/api/login', ['correo' => 'a@b.com', 'contrasena' => 'secreta123'])->assertOk();

        $fallido = AuditoriaEvento::where('nivel', 'WARN')->where('categoria', 'autenticacion')->firstOrFail();
        $this->assertSame('a@b.com', $fallido->contexto['correo_intentado']);
        $this->assertStringNotContainsString('mala', json_encode($fallido->contexto), 'nunca se guarda la contraseña');

        $ok = AuditoriaEvento::where('nivel', 'INFO')->where('categoria', 'autenticacion')->firstOrFail();
        $this->assertSame($u->id, $ok->usuario_id);
    }

    public function test_reserva_y_venta_web_quedan_en_la_tabla_con_su_categoria(): void
    {
        $r = $this->crearEventoVendible(1, 3);
        $cliente = User::factory()->create();

        app(CompraService::class)->reservarAsientos($cliente, $r['evento']->id, [$r['asientoIds'][0]]);

        $e = AuditoriaEvento::where('categoria', 'apartado_boleto')->firstOrFail();
        $this->assertSame($cliente->id, $e->usuario_id);
        $this->assertSame($r['evento']->id, $e->contexto['evento_id']);
    }

    public function test_intento_de_borrar_a_un_admin_queda_como_seguridad_con_el_atacante(): void
    {
        $admin = User::factory()->admin()->create();
        $otro = User::factory()->admin()->create();

        $this->actingAs($admin)->deleteJson("/api/admin/usuarios/{$otro->id}")->assertForbidden();

        $e = AuditoriaEvento::where('categoria', 'seguridad')->firstOrFail();
        $this->assertSame('WARN', $e->nivel);
        $this->assertSame($admin->id, $e->usuario_id);
        $this->assertSame($otro->id, $e->contexto['target_user']);
    }

    // ───────── GET /api/admin/auditoria ─────────

    public function test_solo_el_admin_ve_la_auditoria(): void
    {
        $this->getJson('/api/admin/auditoria')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/admin/auditoria')->assertForbidden();
        $this->actingAs(User::factory()->organizador()->create())->getJson('/api/admin/auditoria/export')->assertForbidden();
    }

    public function test_listado_paginado_mas_reciente_primero_con_usuario_embebido(): void
    {
        $u = User::factory()->create(['nombre' => 'Rodrigo', 'correo' => 'r@k.mx']);
        $this->evento('acceso', 'INFO', $u, now()->subHour()->toDateTimeString());
        $nuevo = $this->evento('login', 'INFO', null, now()->toDateTimeString());
        foreach (range(1, 4) as $i) {
            $this->evento('acceso', 'INFO', $u, now()->subDays($i)->toDateTimeString());
        }

        $r = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/auditoria?per_page=3')->assertOk();

        $r->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 6)->assertJsonPath('meta.per_page', 3)
            ->assertJsonPath('data.0.id', $nuevo->id)
            ->assertJsonStructure(['data' => [['id', 'ocurrido_en', 'nivel', 'categoria', 'categoria_etiqueta', 'accion', 'usuario', 'rol', 'ip', 'entidad_tipo', 'entidad_id', 'contexto']]]);
        $this->assertSame('Rodrigo', $r->json('data.1.usuario.nombre'));
    }

    public function test_per_page_se_limita_a_100(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/auditoria?per_page=5000')->assertStatus(422);
    }

    public function test_filtros_por_categoria_nivel_usuario_y_fechas(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->evento('acceso', 'INFO', $a, '2026-03-10 10:00:00');
        $this->evento('acceso', 'CRIT', $a, '2026-03-12 10:00:00');
        $this->evento('venta_pos', 'INFO', $b, '2026-03-12 11:00:00');
        $admin = User::factory()->admin()->create();

        $q = fn (string $qs) => $this->actingAs($admin)->getJson("/api/admin/auditoria?{$qs}")->assertOk()->json('meta.total');

        $this->assertSame(2, $q('categoria=acceso'));
        $this->assertSame(1, $q('nivel=CRIT'));
        $this->assertSame(2, $q("usuario_id={$a->id}"));
        $this->assertSame(2, $q('desde=2026-03-12&hasta=2026-03-12'), 'el día completo, de 00:00 a 23:59:59');
        $this->assertSame(1, $q("usuario_id={$a->id}&desde=2026-03-11"));
        $this->assertSame(0, $q('categoria=seguridad'));
    }

    public function test_filtros_invalidos_devuelven_422(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/admin/auditoria?nivel=ERROR')->assertStatus(422);
        $this->actingAs($admin)->getJson('/api/admin/auditoria?desde=ayer')->assertStatus(422);
    }

    public function test_exportar_csv_respeta_filtros_y_neutraliza_formulas(): void
    {
        $this->evento('acceso', 'INFO', null, 'now', ['accion' => '=HYPERLINK("http://x")']);
        $this->evento('login');

        $res = $this->actingAs(User::factory()->admin()->create())->get('/api/admin/auditoria/export?categoria=acceso');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $csv = $res->streamedContent();

        $lineas = array_values(array_filter(explode("\n", $csv)));
        $this->assertCount(2, $lineas, 'cabecera + 1 fila filtrada');
        $this->assertStringContainsString('ocurrido_en', $lineas[0]);
        $this->assertStringContainsString("'=HYPERLINK", $lineas[1], 'una celda que empieza con = se escapa');
    }

    public function test_la_ruta_vieja_del_parser_de_archivos_ya_no_existe(): void
    {
        // Sin ruta API, el catch-all de la SPA responde HTML: ya no hay endpoint JSON con entradas de log.
        $res = $this->actingAs(User::factory()->admin()->create())->get('/api/admin/logs/auditoria', ['Accept' => 'application/json']);
        $this->assertStringContainsString('text/html', $res->headers->get('Content-Type'));
    }
}
