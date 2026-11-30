<?php

namespace Tests\Feature;

use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\AuditoriaEvento;
use App\Models\User;
use App\Models\Venta;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Refinamiento UI · Bloque 2: «Mis boletos» incluye las órdenes OXXO pendientes (con su vencimiento), el detalle de la
 * orden trae líneas, vencimiento y factura, el folio sale de un solo accessor y el usuario cambia su propia contraseña.
 */
class RefinamientoBloque2Test extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private function compra(User $cliente, string $metodo, array $r, int $n = 1, bool $factura = false): Venta
    {
        $svc = app(CompraService::class);
        $cliente->forceFill(['telefono_verificado_at' => now()])->save();
        $ids = array_slice($r['asientoIds'], 0, $n);
        $svc->reservarAsientos($cliente, $r['evento']->id, $ids);

        return $svc->procesarCompra($cliente, $r['evento']->id, $ids, $metodo, $factura);
    }

    // ───────── Mis boletos ─────────

    public function test_una_orden_oxxo_pendiente_aparece_en_mis_boletos_con_su_vencimiento(): void
    {
        $r = $this->crearEventoVendible();
        $cliente = User::factory()->create();
        $venta = $this->compra($cliente, 'oxxo', $r, 2);

        $orden = $this->actingAs($cliente)->getJson('/api/mis-boletos')->assertOk()->json('0');

        $this->assertSame([$venta->id, 'pendiente', 'oxxo'], [$orden['id'], $orden['estatus_pago'], $orden['metodo_pago']]);
        // Apartado ≠ pase: solo la butaca; ni QR ni número de control hasta que el pago se acredite.
        $this->assertCount(2, $orden['boletos']);
        foreach ($orden['boletos'] as $b) {
            $this->assertSame(['seccion_pasillo', 'fila_palco', 'numero_asiento'], array_keys($b));
        }
        $detalle = $this->actingAs($cliente)->getJson("/api/ventas/{$venta->id}")->json('boletos.0');
        $this->assertArrayNotHasKey('token_qr', $detalle);
        $this->assertArrayNotHasKey('numero_control', $detalle);
        $this->assertSame($venta->folio, $orden['folio']);
        $this->assertEqualsWithDelta(12 * 3600, now()->diffInSeconds($orden['pago_expira_at'], false), 15);
    }

    public function test_no_listan_ordenes_de_tarjeta_pendientes_ni_oxxo_vencidas_ni_ajenas(): void
    {
        $r = $this->crearEventoVendible(3, 3);
        $cliente = User::factory()->create();
        $otro = User::factory()->create();
        $svc = app(CompraService::class);

        $svc->reservarAsientos($cliente, $r['evento']->id, [$r['asientoIds'][0]]);
        $svc->procesarCompra($cliente, $r['evento']->id, [$r['asientoIds'][0]], 'tarjeta');           // tarjeta pendiente
        $vencida = $this->compra($cliente, 'oxxo', ['evento' => $r['evento'], 'asientoIds' => array_slice($r['asientoIds'], 1)]);
        AsientoEvento::where('venta_id', $vencida->id)->update(['reservado_hasta' => now()->subMinute()]);
        $this->compra($otro, 'oxxo', ['evento' => $r['evento'], 'asientoIds' => array_slice($r['asientoIds'], 3)]);

        $this->actingAs($cliente)->getJson('/api/mis-boletos')->assertOk()->assertExactJson([]);
    }

    public function test_una_orden_pagada_trae_boletos_con_zona_precio_y_apertura_de_puertas(): void
    {
        $r = $this->crearEventoVendible(precio: 450);
        $r['evento']->update(['apertura_puertas_minutos' => 90]);
        $r['teatro']->update(['ciudad' => 'Texcoco']);
        $cliente = User::factory()->create();
        $venta = $this->compra($cliente, 'tarjeta', $r, 2);
        app(CompraService::class)->confirmarPagoAprobado($venta);
        Acceso::where('venta_id', $venta->id)->first()->update(['estatus' => 'validado', 'escaneado_at' => now()]);

        $orden = $this->actingAs($cliente)->getJson('/api/mis-boletos')->assertOk()->json('0');

        $this->assertSame(['pagado', null, 90, 'Texcoco'], [$orden['estatus_pago'], $orden['pago_expira_at'], $orden['evento']['apertura_puertas_minutos'], $orden['evento']['teatro']['ciudad']]);
        $this->assertCount(2, $orden['boletos']);
        $this->assertEquals(450, $orden['boletos'][0]['precio_unitario']);
        $this->assertSame('General', $orden['boletos'][0]['seccion_pasillo']);
        $this->assertNotNull(collect($orden['boletos'])->firstWhere('estatus', 'validado')['escaneado_at']);
        $this->assertArrayNotHasKey('comision_por_boleto', $orden['evento']);
    }

    // ───────── Detalle de la orden ─────────

    public function test_el_detalle_de_la_orden_trae_lineas_vencimiento_y_factura(): void
    {
        $r = $this->crearEventoVendible(precio: 300, comision: 12);
        $cliente = User::factory()->create();
        $venta = $this->compra($cliente, 'oxxo', $r, 2, true);

        $d = $this->actingAs($cliente)->getJson("/api/ventas/{$venta->id}")->assertOk()->json();

        $this->assertSame([['zona_nombre' => 'General', 'cantidad' => 2, 'precio_unitario' => 300, 'comision_unitaria' => 12]], $d['lineas']);
        $this->assertTrue($d['requiere_factura']);
        $this->assertNotNull($d['pago_expira_at']);
        $this->assertSame($venta->folio, $d['folio']);
        $this->assertArrayNotHasKey('comision_por_boleto', $d['evento']);
    }

    public function test_el_detalle_de_una_orden_ajena_sigue_prohibido(): void
    {
        $r = $this->crearEventoVendible();
        $venta = $this->compra(User::factory()->create(), 'oxxo', $r);

        $this->actingAs(User::factory()->create())->getJson("/api/ventas/{$venta->id}")->assertForbidden();
    }

    public function test_el_folio_tiene_seis_digitos(): void
    {
        $venta = new Venta;
        $venta->id = 42;
        $this->assertSame('KT-000042', $venta->folio);
    }

    // ───────── Cambio de contraseña ─────────

    public function test_el_usuario_cambia_su_contrasena_con_la_actual(): void
    {
        $u = User::factory()->create(['contrasena' => 'ClaveVieja#1']);

        $this->actingAs($u)->putJson('/api/user/contrasena', ['contrasena_actual' => 'ClaveVieja#1', 'contrasena' => 'ClaveNueva#2', 'contrasena_confirmation' => 'ClaveNueva#2', 'codigo' => $this->codigoVigente($u)])
            ->assertOk()->assertJsonPath('message', 'Contraseña actualizada correctamente.');

        $this->assertTrue(Hash::check('ClaveNueva#2', $u->fresh()->contrasena));
        $this->assertTrue(AuditoriaEvento::where('accion', 'Contraseña cambiada por el propio usuario')->where('usuario_id', $u->id)->exists());
        $this->assertFalse(AuditoriaEvento::all()->contains(fn ($e) => str_contains(json_encode($e->contexto), 'ClaveNueva')), 'la contraseña nunca se registra');
    }

    public function test_rechaza_contrasena_actual_incorrecta_sin_cambiarla(): void
    {
        $u = User::factory()->create(['contrasena' => 'ClaveVieja#1']);

        $this->actingAs($u)->putJson('/api/user/contrasena', ['contrasena_actual' => 'otra', 'contrasena' => 'ClaveNueva#2', 'contrasena_confirmation' => 'ClaveNueva#2'])
            ->assertStatus(422)->assertJsonValidationErrors('contrasena_actual');

        $this->assertTrue(Hash::check('ClaveVieja#1', $u->fresh()->contrasena));
        $this->assertTrue(AuditoriaEvento::where('nivel', 'WARN')->where('usuario_id', $u->id)->exists());
    }

    public function test_valida_longitud_confirmacion_y_que_sea_distinta(): void
    {
        $u = User::factory()->create(['contrasena' => 'ClaveVieja#1']);
        $envia = fn (array $c) => $this->actingAs($u)->putJson('/api/user/contrasena', ['contrasena_actual' => 'ClaveVieja#1'] + $c);

        $envia(['contrasena' => 'corta', 'contrasena_confirmation' => 'corta'])->assertJsonValidationErrors('contrasena');
        $envia(['contrasena' => 'ClaveNueva#2', 'contrasena_confirmation' => 'distinta'])->assertJsonValidationErrors('contrasena');
        $envia(['contrasena' => 'ClaveVieja#1', 'contrasena_confirmation' => 'ClaveVieja#1'])->assertJsonValidationErrors('contrasena');
        $this->assertTrue(Hash::check('ClaveVieja#1', $u->fresh()->contrasena));
    }

    public function test_sin_sesion_no_se_puede_cambiar_la_contrasena(): void
    {
        $this->putJson('/api/user/contrasena', [])->assertUnauthorized();
    }

    public function test_el_limite_de_cambios_es_propio_y_no_lo_consumen_otras_rutas_del_usuario(): void
    {
        $u = User::factory()->create(['contrasena' => 'ClaveVieja#1']);
        // Muchas peticiones normales del mismo usuario no agotan el contador del cambio de contraseña.
        for ($i = 0; $i < 8; $i++) {
            $this->actingAs($u)->getJson('/api/mis-boletos')->assertOk();
        }
        $this->actingAs($u)->putJson('/api/user/contrasena', ['contrasena_actual' => 'mala', 'contrasena' => 'ClaveNueva#2', 'contrasena_confirmation' => 'ClaveNueva#2'])->assertStatus(422);

        // Y sí frena la fuerza bruta: el sexto intento en un minuto responde 429.
        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($u)->putJson('/api/user/contrasena', ['contrasena_actual' => 'mala', 'contrasena' => 'ClaveNueva#2', 'contrasena_confirmation' => 'ClaveNueva#2'])->assertStatus(422);
        }
        $this->actingAs($u)->putJson('/api/user/contrasena', ['contrasena_actual' => 'mala', 'contrasena' => 'ClaveNueva#2', 'contrasena_confirmation' => 'ClaveNueva#2'])->assertStatus(429);
    }
}
