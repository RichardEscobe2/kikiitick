<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\Suscripcion;
use App\Models\Teatro;
use App\Models\User;
use App\Services\LayoutRecintoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/**
 * La comisión por boleto la fija la suscripción pactada (cotización aprobada), nunca el organizador:
 * el evento guarda un snapshot de ella. También cubre el alta de la suscripción al aprobar, GET /api/suscripcion
 * y el comando programado que marca vencimientos.
 */
class ComisionPactadaTest extends TestCase
{
    use CreaSolicitudesSaaS, RefreshDatabase;

    private function recintoDe(User $org): Teatro
    {
        $t = Teatro::create(['usuario_id' => $org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 12]);
        app(LayoutRecintoService::class)->crearInicial($t, ['tipo' => 'frontal', 'filas' => 3, 'asientos_por_fila' => 4]);

        return $t->fresh();
    }

    private function payloadEvento(Teatro $t, array $extra = []): array
    {
        return array_merge([
            'teatro_id' => $t->id, 'titulo' => 'Torneo', 'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Deportes',
            'fecha_hora' => now()->addDays(10)->toDateTimeString(),
        ], $extra);
    }

    // ───────── T2.1 / T2.3: el organizador no puede fijar su comisión ─────────

    public function test_organizador_que_envia_comision_cero_obtiene_la_comision_pactada(): void
    {
        $org = User::factory()->organizador()->conSuscripcion(12)->create();
        $t = $this->recintoDe($org);

        $res = $this->actingAs($org)->postJson('/api/organizador/eventos', $this->payloadEvento($t, ['comision_fija_empresa' => 0]))->assertCreated();

        $this->assertSame('12.00', Evento::findOrFail($res->json('evento.id'))->comision_fija_empresa);
    }

    public function test_organizador_sin_suscripcion_vigente_no_puede_crear_eventos(): void
    {
        $org = User::factory()->organizador()->create();
        $t = $this->recintoDe($org);

        $this->actingAs($org)->postJson('/api/organizador/eventos', $this->payloadEvento($t))
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'suscripción'));
        $this->assertSame(0, Evento::count());
    }

    public function test_suscripcion_vencida_tampoco_permite_crear_eventos(): void
    {
        $org = User::factory()->organizador()->create();
        Suscripcion::create(['usuario_id' => $org->id, 'monto_anual' => 1, 'comision_por_boleto' => 5, 'vigente_desde' => '2024-01-01', 'vigente_hasta' => '2025-01-01', 'estatus' => 'vencida']);

        $this->actingAs($org)->postJson('/api/organizador/eventos', $this->payloadEvento($this->recintoDe($org)))->assertStatus(422);
    }

    public function test_admin_crea_evento_con_la_comision_de_la_suscripcion_del_dueno_del_recinto(): void
    {
        $org = User::factory()->organizador()->conSuscripcion(15)->create();
        $res = $this->actingAs(User::factory()->admin()->create())
            ->postJson('/api/organizador/eventos', $this->payloadEvento($this->recintoDe($org), ['comision_fija_empresa' => 1]))->assertCreated();

        $this->assertSame('15.00', Evento::findOrFail($res->json('evento.id'))->comision_fija_empresa);
    }

    public function test_el_recinto_vinculado_manda_sobre_la_suscripcion_mas_reciente_del_dueno(): void
    {
        $org = User::factory()->organizador()->conSuscripcion(12)->create();
        $t = $this->recintoDe($org);
        $otra = Suscripcion::create(['usuario_id' => $org->id, 'monto_anual' => 1, 'comision_por_boleto' => 9, 'vigente_desde' => today(), 'vigente_hasta' => today()->addDays(400), 'estatus' => 'activa']);
        $t->update(['suscripcion_id' => $otra->id]);

        $res = $this->actingAs($org)->postJson('/api/organizador/eventos', $this->payloadEvento($t))->assertCreated();
        $this->assertSame('9.00', Evento::findOrFail($res->json('evento.id'))->comision_fija_empresa);
    }

    public function test_editar_un_evento_no_modifica_la_comision_aunque_se_envie(): void
    {
        $org = User::factory()->organizador()->conSuscripcion(12)->create();
        $t = $this->recintoDe($org);
        $id = $this->actingAs($org)->postJson('/api/organizador/eventos', $this->payloadEvento($t))->json('evento.id');

        $this->actingAs($org)->putJson("/api/organizador/eventos/{$id}", $this->payloadEvento($t, ['estatus' => 'borrador', 'comision_fija_empresa' => 0]))->assertOk();
        $this->assertSame('12.00', Evento::findOrFail($id)->comision_fija_empresa);
    }

    // ───────── T2.2: suscripción al aprobar ─────────

    public function test_aprobar_crea_suscripcion_con_la_renta_de_los_recintos_aprobados_y_la_comision_cotizada(): void
    {
        $cliente = User::factory()->create();
        $sol = $this->solicitudEnEsperaPago($cliente, [28000, 20000, 9000], 12);
        [$a, $b, $c] = $sol->recintos->pluck('id')->all();

        $this->actingAs(User::factory()->admin()->create())->putJson("/api/admin/solicitudes-organizador/{$sol->id}/aprobar", [
            'recintos_aprobados' => [$a, $b], 'motivos' => [$c => 'Aforo no conforme'],
        ])->assertOk();

        $susc = Suscripcion::where('usuario_id', $cliente->id)->firstOrFail();
        $this->assertSame('48000.00', $susc->monto_anual, 'el recinto rechazado no se cobra');
        $this->assertSame('12.00', $susc->comision_por_boleto);
        $this->assertSame($sol->id, $susc->solicitud_id);
        $this->assertSame('activa', $susc->estatus);
        $this->assertTrue($susc->vigente_desde->isToday());
        $this->assertTrue($susc->vigente_hasta->isSameDay(today()->addYear()));
        $this->assertSame(2, Teatro::where('suscripcion_id', $susc->id)->count());
    }

    public function test_aprobar_sin_renta_por_recinto_usa_el_monto_global_de_la_cotizacion(): void
    {
        $cliente = User::factory()->create();
        $sol = $this->solicitudEnEsperaPago($cliente, [null, null], 5);
        $sol->update(['monto_anual_cotizado' => 30000]);

        $this->actingAs(User::factory()->admin()->create())->putJson("/api/admin/solicitudes-organizador/{$sol->id}/aprobar", [
            'recintos_aprobados' => $sol->recintos->pluck('id')->all(),
        ])->assertOk();

        $this->assertSame('30000.00', Suscripcion::where('usuario_id', $cliente->id)->firstOrFail()->monto_anual);
    }

    public function test_una_aprobacion_fallida_no_deja_suscripcion_huerfana(): void
    {
        $cliente = User::factory()->create();
        $sol = $this->solicitudEnEsperaPago($cliente);

        $this->actingAs(User::factory()->admin()->create())->putJson("/api/admin/solicitudes-organizador/{$sol->id}/aprobar", ['recintos_aprobados' => [999999]])->assertStatus(422);
        $this->assertSame(0, Suscripcion::count());
    }

    // ───────── T2.15: GET /api/suscripcion y comando de vencimiento ─────────

    public function test_get_suscripcion_devuelve_la_vigente_con_dias_restantes_y_recintos(): void
    {
        $org = User::factory()->organizador()->conSuscripcion(12, 48000)->create();
        $t = $this->recintoDe($org);
        $t->update(['suscripcion_id' => $org->suscripciones()->first()->id]);

        $this->actingAs($org)->getJson('/api/suscripcion')->assertOk()
            ->assertJsonPath('data.estatus', 'activa')
            ->assertJsonPath('data.comision_por_boleto', 12)
            ->assertJsonPath('data.monto_anual', 48000)
            ->assertJsonPath('data.dias_restantes', 365)
            ->assertJsonPath('data.recintos.0.id', $t->id);
    }

    public function test_get_suscripcion_sin_suscripcion_devuelve_null_y_a_otros_roles_403(): void
    {
        $org = User::factory()->organizador()->create();
        $this->actingAs($org)->getJson('/api/suscripcion')->assertOk()->assertJsonPath('data', null);
        $this->actingAs(User::factory()->create())->getJson('/api/suscripcion')->assertForbidden();
    }

    public function test_comando_marca_por_vencer_a_30_dias_y_vencida_al_pasar_la_fecha(): void
    {
        $org = User::factory()->organizador()->create();
        $mk = fn (string $hasta, string $estatus = 'activa') => Suscripcion::create([
            'usuario_id' => $org->id, 'monto_anual' => 1, 'comision_por_boleto' => 1, 'vigente_desde' => '2025-01-01', 'vigente_hasta' => $hasta, 'estatus' => $estatus,
        ]);
        $lejana = $mk(today()->addDays(31)->toDateString());
        $limite = $mk(today()->addDays(30)->toDateString());
        $hoy = $mk(today()->toDateString());
        $ayer = $mk(today()->subDay()->toDateString());

        Artisan::call('suscripciones:actualizar');

        $this->assertSame('activa', $lejana->fresh()->estatus);
        $this->assertSame('por_vencer', $limite->fresh()->estatus);
        $this->assertSame('por_vencer', $hoy->fresh()->estatus, 'el último día aún está vigente');
        $this->assertSame('vencida', $ayer->fresh()->estatus);

        Artisan::call('suscripciones:actualizar'); // idempotente
        $this->assertSame('vencida', $ayer->fresh()->estatus);
    }

    public function test_la_factoria_de_suscripciones_cubre_los_tres_estados(): void
    {
        $this->assertSame('activa', Suscripcion::factory()->create()->estatus);
        $this->assertSame('vencida', Suscripcion::factory()->vencida()->create()->estatus);
        $this->assertSame('por_vencer', Suscripcion::factory()->porVencer(5)->create()->estatus);
        $this->assertSame(1, Suscripcion::factory()->vencida()->create()->usuario->suscripciones()->count());
    }

    public function test_comando_esta_programado_a_diario(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('suscripciones:actualizar')->assertExitCode(0);
    }
}
