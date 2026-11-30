<?php

namespace Tests\Feature;

use App\Exceptions\CompraException;
use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\DetalleVenta;
use App\Models\User;
use App\Models\Venta;
use App\Models\ZonaEvento;
use App\Services\AccesoSeguridad;
use App\Services\CompraService;
use App\Services\EventoComercialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Etapa 3: compra online y de taquilla sobre el modelo por evento. Reserva ATÓMICA y optimista
 * (UPDATE condicional + lock_version, sin lockForUpdate sobre filas inexistentes), líneas de
 * venta por asiento con precio/zona congelados y boletos enlazados a su butaca con HMAC.
 */
class CompraModeloPorEventoTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private CompraService $compra;

    protected function setUp(): void
    {
        parent::setUp();
        $this->compra = app(CompraService::class);
    }

    private function estado(int $eventoId, int $asientoId): AsientoEvento
    {
        return AsientoEvento::where('evento_id', $eventoId)->where('asiento_id', $asientoId)->firstOrFail();
    }

    private function expirarReserva(int $eventoId, int $asientoId): void
    {
        AsientoEvento::where('evento_id', $eventoId)->where('asiento_id', $asientoId)->update(['reservado_hasta' => now()->subMinute()]);
    }

    private function contenidoNuevoDeAuditoria(callable $accion): string
    {
        $archivo = $this->archivoAuditoriaDeHoy();
        $inicio = file_exists($archivo) ? filesize($archivo) : 0;
        $accion();

        return file_exists($archivo) ? substr(file_get_contents($archivo), $inicio) : '';
    }

    // ───────────────────────── Reserva atómica ─────────────────────────

    public function test_reserva_marca_las_butacas_y_avanza_la_version(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        $v0 = $this->estado($e->id, $ids[0])->lock_version;

        $r = $this->compra->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1]]);

        $this->assertSame(300, $r['tiempo_limite_seg']);
        $a = $this->estado($e->id, $ids[0]);
        $this->assertSame(['reservado', $cliente->id], [$a->estado, $a->reservado_por_usuario_id]);
        $this->assertGreaterThan($v0, $a->lock_version);
        $this->assertEqualsWithDelta(300, now()->diffInSeconds($a->reservado_hasta, false), 5);
    }

    public function test_no_reserva_butacas_sin_zona_sin_tarifa_ni_ajenas_al_evento(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible(2, 3);
        ['asientoIds' => $idsOtro] = $this->crearEventoVendible();
        $cliente = User::factory()->create();

        // Butaca sin zona.
        app(EventoComercialService::class)->asignar($e, [['zona_evento_id' => null, 'asiento_ids' => [$ids[0]]]]);
        // Butaca en una zona sin tarifa (situación que la publicación impide, pero se defiende igual en la venta).
        $cero = ZonaEvento::create(['evento_id' => $e->id, 'nombre' => 'Cero', 'precio_base' => 0]);
        AsientoEvento::where('evento_id', $e->id)->where('asiento_id', $ids[1])->update(['zona_evento_id' => $cero->id]);

        foreach ([[$ids[0]], [$ids[1]], [$idsOtro[0]], [999999]] as $pedido) {
            try {
                $this->compra->reservarAsientos($cliente, $e->id, $pedido);
                $this->fail('Debió rechazar '.json_encode($pedido));
            } catch (CompraException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, AsientoEvento::where('evento_id', $e->id)->where('estado', 'reservado')->count());
    }

    public function test_no_reserva_en_un_evento_que_no_esta_activo(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $e->update(['estatus' => 'finalizado']);

        $this->expectException(CompraException::class);
        $this->compra->reservarAsientos(User::factory()->create(), $e->id, [$ids[0]]);
    }

    public function test_una_reserva_vigente_de_otro_bloquea_pero_una_expirada_se_puede_tomar_y_la_propia_se_renueva(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$a, $b] = [User::factory()->create(), User::factory()->create()];

        $this->compra->reservarAsientos($a, $e->id, [$ids[0]]);
        try {
            $this->compra->reservarAsientos($b, $e->id, [$ids[0]]);
            $this->fail('B no debió poder tomar una butaca reservada vigente');
        } catch (CompraException) {
            $this->assertSame($a->id, $this->estado($e->id, $ids[0])->reservado_por_usuario_id);
        }

        $this->compra->reservarAsientos($a, $e->id, [$ids[0]]); // renovar la propia no es conflicto

        $this->expirarReserva($e->id, $ids[0]);
        $this->compra->reservarAsientos($b, $e->id, [$ids[0]]);
        $this->assertSame($b->id, $this->estado($e->id, $ids[0])->reservado_por_usuario_id);
    }

    public function test_reserva_todo_o_nada(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $this->compra->reservarAsientos($a, $e->id, [$ids[1]]);

        try {
            $this->compra->reservarAsientos($b, $e->id, [$ids[0], $ids[1]]); // la segunda ya es de A
            $this->fail('Debió fallar completo');
        } catch (CompraException) {
            $this->assertSame('disponible', $this->estado($e->id, $ids[0])->estado); // la libre NO quedó apartada a medias
        }
    }

    public function test_de_veinte_compradores_sobre_la_misma_butaca_gana_exactamente_uno(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $ganadores = 0;

        foreach (User::factory()->count(20)->create() as $u) {
            try {
                $this->compra->reservarAsientos($u, $e->id, [$ids[0]]);
                $ganadores++;
            } catch (CompraException) {
            }
        }

        $this->assertSame(1, $ganadores);
        $this->assertSame(1, AsientoEvento::where('evento_id', $e->id)->where('estado', 'reservado')->count());
    }

    /**
     * Simula que un rival gana la carrera: justo antes del UPDATE condicional de quien compra, el rival
     * (otra transacción que ya confirmó) toma la butaca. Se devuelve un snapshot de la fila tomado
     * INMEDIATAMENTE después del UPDATE del comprador (antes de que su transacción haga rollback).
     *
     * @return object{gano:bool, despues:?object}
     */
    private function simularRival(int $eventoId, int $asientoId, int $rivalId): object
    {
        $estado = (object) ['gano' => false, 'despues' => null, 'enListener' => false];

        DB::connection()->beforeExecuting(function (string $query) use ($estado, $eventoId, $asientoId, $rivalId) {
            if (! $estado->gano && str_starts_with(strtolower($query), 'update') && str_contains($query, 'asientos_evento') && str_contains($query, 'lock_version')) {
                $estado->gano = true;
                DB::table('asientos_evento')->where('evento_id', $eventoId)->where('asiento_id', $asientoId)->update([
                    'estado' => 'reservado', 'reservado_por_usuario_id' => $rivalId, 'reservado_hasta' => now()->addMinutes(5),
                ]);
            }
        });

        DB::listen(function ($q) use ($estado, $eventoId, $asientoId) {
            if ($estado->gano && ! $estado->despues && ! $estado->enListener
                && str_starts_with(strtolower($q->sql), 'update') && str_contains($q->sql, 'lock_version')) {
                $estado->enListener = true;
                $estado->despues = DB::table('asientos_evento')->where('evento_id', $eventoId)->where('asiento_id', $asientoId)->first();
            }
        });

        return $estado;
    }

    /**
     * Carrera determinista: entre la validación y la escritura de B, un rival gana la butaca. El UPDATE
     * condicional de B debe afectar 0 filas y fallar limpio SIN pisar la reserva del ganador (con el
     * viejo lockForUpdate + upsert, la escritura de B sobrescribía a A).
     */
    public function test_la_escritura_condicional_no_pisa_a_un_rival_que_gano_la_carrera(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$rival, $b] = [User::factory()->create(), User::factory()->create()];
        $carrera = $this->simularRival($e->id, $ids[0], $rival->id);

        try {
            $this->compra->reservarAsientos($b, $e->id, [$ids[0]]);
            $this->fail('B no debió ganar: el rival ya tenía la butaca');
        } catch (CompraException) {
            $this->assertTrue($carrera->gano, 'la intercepción debió ejecutarse');
        }

        $this->assertNotNull($carrera->despues);
        $this->assertSame([$rival->id, 'reservado'], [(int) $carrera->despues->reservado_por_usuario_id, $carrera->despues->estado]);
    }

    public function test_endpoint_de_reserva_responde_200_y_422_en_conflicto(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$a, $b] = [User::factory()->create(), User::factory()->create()];

        $this->actingAs($a)->postJson('/api/boletos/reservar', ['evento_id' => $e->id, 'asiento_ids' => [$ids[0]]])->assertOk();
        $this->actingAs($b)->postJson('/api/boletos/reservar', ['evento_id' => $e->id, 'asiento_ids' => [$ids[0]]])->assertStatus(422);
    }

    // ───────────────────────── Compra online (orden pendiente) ─────────────────────────

    public function test_la_orden_congela_precio_comision_y_zona_por_asiento_y_emite_accesos_firmados(): void
    {
        ['evento' => $e, 'zona' => $z, 'asientoIds' => $ids] = $this->crearEventoVendible(2, 3, 300, 10);
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1]]);

        $venta = $this->compra->procesarCompra($cliente, $e->id, [$ids[0], $ids[1]], 'tarjeta');

        $this->assertSame([$e->id, 'pendiente', 'tarjeta'], [$venta->evento_id, $venta->estatus_pago, $venta->metodo_pago]);
        $this->assertEquals([600, 20, 620], [(float) $venta->monto_neto, (float) $venta->total_comisiones, (float) $venta->monto_total]);

        $lineas = DetalleVenta::where('venta_id', $venta->id)->get();
        $this->assertCount(2, $lineas);
        foreach ($lineas as $l) {
            $this->assertSame([1, 'General', $z->id, $e->id], [$l->cantidad, $l->zona_nombre, $l->zona_evento_id, $l->evento_id]);
            $this->assertEquals([300, 10, 300], [(float) $l->precio_unitario, (float) $l->comision_unitaria, (float) $l->subtotal]);
            $this->assertNull($l->boleto_evento_id);
            $this->assertNotNull($l->asiento_evento_id);
        }

        $accesos = Acceso::where('venta_id', $venta->id)->get();
        $this->assertCount(2, $accesos);
        foreach ($accesos as $a) {
            $this->assertSame($lineas->firstWhere('asiento_evento_id', $a->asiento_evento_id)->id, $a->detalle_venta_id);
            $this->assertSame('General', $a->seccion_pasillo);
            $this->assertSame('pendiente', $a->estatus);
            $this->assertTrue(AccesoSeguridad::esValido($a));
        }
        $this->assertSame($venta->id, $this->estado($e->id, $ids[0])->venta_id);
    }

    public function test_el_historial_no_cambia_si_despues_se_edita_el_precio_o_el_nombre_de_la_zona(): void
    {
        ['evento' => $e, 'zona' => $z, 'asientoIds' => $ids] = $this->crearEventoVendible(2, 3, 300, 10);
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0]]);
        $venta = $this->compra->procesarCompra($cliente, $e->id, [$ids[0]], 'tarjeta');
        $this->compra->confirmarPagoAprobado($venta);

        app(EventoComercialService::class)->actualizarZona($z, ['nombre' => 'VIP Renombrada', 'precio_base' => 999]);

        $l = DetalleVenta::where('venta_id', $venta->id)->first();
        $this->assertSame('General', $l->zona_nombre);
        $this->assertEquals(300, (float) $l->precio_unitario);
        $this->assertEquals(300, (float) $l->subtotal);
        $this->assertEquals(310, (float) $venta->fresh()->monto_total);

        // La siguiente venta ya usa el precio nuevo.
        $b = User::factory()->create();
        $this->compra->reservarAsientos($b, $e->id, [$ids[1]]);
        $v2 = $this->compra->procesarCompra($b, $e->id, [$ids[1]], 'tarjeta');
        $this->assertEquals(999, (float) DetalleVenta::where('venta_id', $v2->id)->value('precio_unitario'));
    }

    public function test_reintentar_la_misma_orden_es_idempotente_y_no_duplica_ventas(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1]]);

        $v1 = $this->compra->procesarCompra($cliente, $e->id, [$ids[0], $ids[1]], 'tarjeta');
        $v2 = $this->compra->procesarCompra($cliente, $e->id, [$ids[1], $ids[0]], 'tarjeta'); // reintento tras un fallo de pago

        $this->assertSame($v1->id, $v2->id);
        $this->assertSame(1, Venta::count());
        $this->assertSame(2, DetalleVenta::count());
        $this->assertSame(2, Acceso::count());
    }

    public function test_no_compra_sin_reserva_propia_vigente(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$a, $b] = [User::factory()->create(), User::factory()->create()];

        try {
            $this->compra->procesarCompra($a, $e->id, [$ids[0]]); // nunca reservó
            $this->fail();
        } catch (CompraException) {
            $this->addToAssertionCount(1);
        }

        $this->compra->reservarAsientos($a, $e->id, [$ids[0]]);
        try {
            $this->compra->procesarCompra($b, $e->id, [$ids[0]]); // reserva ajena
            $this->fail();
        } catch (CompraException) {
            $this->addToAssertionCount(1);
        }

        $this->expirarReserva($e->id, $ids[0]);
        try {
            $this->compra->procesarCompra($a, $e->id, [$ids[0]]); // expiró
            $this->fail();
        } catch (CompraException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, Venta::count()); // ninguna venta fantasma
    }

    public function test_pago_en_efectivo_aparta_la_butaca_12_horas(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create(['telefono_verificado_at' => now()]);
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0]]);

        $this->compra->procesarCompra($cliente, $e->id, [$ids[0]], 'oxxo');

        $this->assertEqualsWithDelta(12 * 3600, now()->diffInSeconds($this->estado($e->id, $ids[0])->reservado_hasta, false), 10);
    }

    public function test_la_comision_de_cada_boleto_es_la_del_evento_mas_la_de_su_zona_y_queda_congelada(): void
    {
        ['evento' => $e, 'zona' => $z, 'asientoIds' => $ids] = $this->crearEventoVendible(2, 3, 300, 10); // evento: $10 por boleto
        app(EventoComercialService::class)->actualizarZona($z, ['comision_unitaria' => 5]);              // zona: +$5
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1]]);

        $venta = $this->compra->procesarCompra($cliente, $e->id, [$ids[0], $ids[1]], 'tarjeta');

        $this->assertEquals([600, 30, 630], [(float) $venta->monto_neto, (float) $venta->total_comisiones, (float) $venta->monto_total]); // 2 × (10 + 5)
        foreach (DetalleVenta::where('venta_id', $venta->id)->get() as $l) {
            $this->assertEquals(15, (float) $l->comision_unitaria);
        }

        // Cambiar la comisión de la zona después NO altera la venta ya hecha.
        app(EventoComercialService::class)->actualizarZona($z, ['comision_unitaria' => 99]);
        $this->assertEquals(15, (float) DetalleVenta::where('venta_id', $venta->id)->value('comision_unitaria'));
        $this->assertEquals(30, (float) $venta->fresh()->total_comisiones);

        // Y el mapa público la expone para que el comprador vea el total correcto antes de reservar.
        $this->getJson("/api/eventos/{$e->id}/mapa")->assertJsonPath('zonas.0.comision_unitaria', 99);
    }

    public function test_la_taquilla_no_cobra_ninguna_comision_ni_la_del_evento_ni_la_de_la_zona(): void
    {
        ['evento' => $e, 'zona' => $z, 'asientoIds' => $ids] = $this->crearEventoVendible(2, 3, 300, 10);
        app(EventoComercialService::class)->actualizarZona($z, ['comision_unitaria' => 5]);
        $vendedor = User::factory()->create(['rol' => 'vendedor']);

        $venta = $this->compra->comprarEnTaquilla($vendedor, $e->id, [$ids[0]], 'efectivo');

        $this->assertEquals([300, 0, 300], [(float) $venta->monto_neto, (float) $venta->total_comisiones, (float) $venta->monto_total]);
        $this->assertEquals(0, (float) DetalleVenta::where('venta_id', $venta->id)->value('comision_unitaria'));
    }

    // ───────────────────────── Confirmación y cancelación ─────────────────────────

    public function test_confirmar_el_pago_vende_las_butacas_y_es_idempotente(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0], $ids[1]]);
        $venta = $this->compra->procesarCompra($cliente, $e->id, [$ids[0], $ids[1]]);

        $nuevo = $this->contenidoNuevoDeAuditoria(function () use ($venta, &$primera, &$segunda) {
            $primera = $this->compra->confirmarPagoAprobado($venta);
            $segunda = $this->compra->confirmarPagoAprobado($venta);
        });

        $this->assertTrue($primera);
        $this->assertFalse($segunda);
        $this->assertSame('pagado', $venta->fresh()->estatus_pago);
        $this->assertSame(2, AsientoEvento::where('venta_id', $venta->id)->where('estado', 'vendido')->whereNull('reservado_hasta')->count());
        $this->assertSame(1, substr_count($nuevo, 'AUDITORIA_VENTA_WEB: Venta exitosa'));
        $this->assertStringContainsString('"cantidad_asientos":2', $nuevo);
        $this->assertStringContainsString('"evento_id":'.$e->id, $nuevo);
    }

    public function test_un_pago_tardio_recupera_las_butacas_si_nadie_las_tomo(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$cliente, $otro] = [User::factory()->create(), User::factory()->create()];
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0]]);
        $venta = $this->compra->procesarCompra($cliente, $e->id, [$ids[0]]);

        $this->expirarReserva($e->id, $ids[0]);
        $this->compra->reservarAsientos($otro, $e->id, [$ids[1]]); // dispara la limpieza de reservas expiradas
        $this->assertSame('disponible', $this->estado($e->id, $ids[0])->estado);

        $this->assertTrue($this->compra->confirmarPagoAprobado($venta));
        $this->assertSame('vendido', $this->estado($e->id, $ids[0])->estado);
        $this->assertSame('pendiente', Acceso::where('venta_id', $venta->id)->value('estatus')); // su boleto sigue vigente
    }

    public function test_un_pago_tardio_no_le_roba_la_butaca_a_quien_la_tomo_y_se_reembolsa(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$cliente, $otro] = [User::factory()->create(), User::factory()->create()];
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0]]);
        $venta = $this->compra->procesarCompra($cliente, $e->id, [$ids[0]]);

        $this->expirarReserva($e->id, $ids[0]);
        $this->compra->reservarAsientos($otro, $e->id, [$ids[0]]); // el otro toma la butaca liberada

        $nuevo = $this->contenidoNuevoDeAuditoria(fn () => $this->compra->confirmarPagoAprobado($venta));

        $a = $this->estado($e->id, $ids[0]);
        $this->assertSame(['reservado', $otro->id], [$a->estado, $a->reservado_por_usuario_id]); // intacta
        $this->assertSame('revocado', Acceso::where('venta_id', $venta->id)->value('estatus'));  // no se admite doble entrada
        $this->assertSame('reembolso_pendiente', $venta->fresh()->estatus_pago);                  // nunca «pagado» sin boleto
        $this->assertStringContainsString('AUDITORIA_PAGO_REEMBOLSO', $nuevo);
        $this->assertStringContainsString('"venta_id":'.$venta->id, $nuevo);
    }

    public function test_cancelar_una_orden_pendiente_libera_butacas_y_revoca_boletos(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0]]);
        $venta = $this->compra->procesarCompra($cliente, $e->id, [$ids[0]]);

        $this->assertTrue($this->compra->cancelarVentaPendiente($venta));
        $this->assertFalse($this->compra->cancelarVentaPendiente($venta)); // idempotente

        $a = $this->estado($e->id, $ids[0]);
        $this->assertSame(['disponible', null, null], [$a->estado, $a->venta_id, $a->reservado_por_usuario_id]);
        $this->assertSame('cancelado', $venta->fresh()->estatus_pago);
        $this->assertSame('revocado', Acceso::where('venta_id', $venta->id)->value('estatus'));
        // El histórico de la orden cancelada se conserva.
        $this->assertSame(1, DetalleVenta::where('venta_id', $venta->id)->count());
    }

    // ───────────────────────── Taquilla ─────────────────────────

    public function test_la_venta_de_taquilla_vende_de_inmediato_con_lineas_por_asiento(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible(2, 3, 300, 10);
        $vendedor = User::factory()->create(['rol' => 'vendedor']);

        $venta = $this->compra->comprarEnTaquilla($vendedor, $e->id, [$ids[0], $ids[1], $ids[2]], 'efectivo');

        $this->assertSame([$e->id, 'pagado', 'efectivo', $vendedor->id], [$venta->evento_id, $venta->estatus_pago, $venta->metodo_pago, $venta->vendido_por_usuario_id]);
        $this->assertEquals([900, 0, 900], [(float) $venta->monto_neto, (float) $venta->total_comisiones, (float) $venta->monto_total]);
        $this->assertSame(3, DetalleVenta::where('venta_id', $venta->id)->where('zona_nombre', 'General')->count());
        $this->assertSame(3, AsientoEvento::where('venta_id', $venta->id)->where('estado', 'vendido')->count());
        foreach (Acceso::where('venta_id', $venta->id)->get() as $a) {
            $this->assertTrue(AccesoSeguridad::esValido($a));
        }
    }

    public function test_taquilla_no_vende_butacas_ocupadas_reservadas_vigentes_ni_sin_tarifa_pero_si_reservas_expiradas(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$cliente, $vendedor] = [User::factory()->create(), User::factory()->create(['rol' => 'vendedor'])];

        $this->compra->reservarAsientos($cliente, $e->id, [$ids[0]]);
        try {
            $this->compra->comprarEnTaquilla($vendedor, $e->id, [$ids[0], $ids[1]], 'efectivo');
            $this->fail('La butaca reservada vigente no se vende en taquilla');
        } catch (CompraException) {
            $this->assertSame('disponible', $this->estado($e->id, $ids[1])->estado); // todo o nada
            $this->assertSame(0, Venta::count());
        }

        $this->expirarReserva($e->id, $ids[0]);
        $this->assertNotNull($this->compra->comprarEnTaquilla($vendedor, $e->id, [$ids[0]], 'efectivo'));

        $this->expectException(CompraException::class);
        $this->compra->comprarEnTaquilla($vendedor, $e->id, [$ids[0]], 'efectivo'); // ya vendida
    }

    public function test_taquilla_no_pisa_a_un_rival_que_gana_la_carrera(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        [$cliente, $vendedor] = [User::factory()->create(), User::factory()->create(['rol' => 'vendedor'])];
        $carrera = $this->simularRival($e->id, $ids[0], $cliente->id);

        try {
            $this->compra->comprarEnTaquilla($vendedor, $e->id, [$ids[0]], 'efectivo');
            $this->fail();
        } catch (CompraException) {
            $this->assertTrue($carrera->gano);
        }

        $this->assertSame([$cliente->id, 'reservado'], [(int) $carrera->despues->reservado_por_usuario_id, $carrera->despues->estado]);
        $this->assertSame(0, Venta::count()); // la venta creada se revirtió con la transacción
        $this->assertSame(0, Acceso::count());
    }

    // ───────────────────────── Mapa público ─────────────────────────

    public function test_el_mapa_no_muestra_como_ocupada_una_reserva_expirada(): void
    {
        ['evento' => $e, 'asientoIds' => $ids] = $this->crearEventoVendible();
        $this->compra->reservarAsientos(User::factory()->create(), $e->id, [$ids[0], $ids[1]]);
        $this->expirarReserva($e->id, $ids[0]);

        $mapa = collect($this->getJson("/api/eventos/{$e->id}/mapa")->assertOk()->json('asientos'))->keyBy('id');

        $this->assertSame('disponible', $mapa[$ids[0]]['estatus']); // la reserva venció aunque aún no corrió la limpieza
        $this->assertSame('reservado', $mapa[$ids[1]]['estatus']);
    }
}
