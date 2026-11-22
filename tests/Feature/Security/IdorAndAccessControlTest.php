<?php

namespace Tests\Feature\Security;

use App\Models\Acceso;
use App\Models\Taquilla;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\SolicitudRechazadaNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/**
 * OWASP A01 / API1 (BOLA/IDOR): ningún rol puede consultar, modificar ni dictaminar recursos AJENOS cambiando ids en la URL o
 * en el payload. Un recurso ajeno responde 403 o 404 (nunca 2xx) y no se modifica.
 */
class IdorAndAccessControlTest extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, RefreshDatabase;

    private array $a;       // evento vendible del organizador A

    private array $b;       // evento vendible del organizador B

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->crearEventoVendible(2, 3, 300, 10);
        $this->b = $this->crearEventoVendible(2, 3, 150, 5);
    }

    private function denegado($respuesta, string $que): void
    {
        $this->assertContains($respuesta->status(), [403, 404], "{$que}: debía ser 403/404 y fue {$respuesta->status()}");
    }

    public function test_un_organizador_no_toca_eventos_zonas_ni_recintos_de_otro(): void
    {
        $org = $this->b['organizador'];
        $evento = $this->a['evento'];
        $zona = $this->a['zona'];
        $teatro = $this->a['teatro'];
        $this->actingAs($org);

        $this->denegado($this->putJson("/api/organizador/eventos/{$evento->id}", ['teatro_id' => $teatro->id, 'titulo' => 'Hackeado', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(9)->toDateTimeString(), 'estatus' => 'borrador']), 'editar evento ajeno');
        $this->denegado($this->deleteJson("/api/organizador/eventos/{$evento->id}"), 'borrar evento ajeno');
        $this->denegado($this->patchJson("/api/organizador/eventos/{$evento->id}/estatus", ['estatus' => 'finalizado']), 'cambiar estatus ajeno');
        $this->denegado($this->getJson("/api/organizador/eventos/{$evento->id}/configuracion"), 'configuración ajena');
        $this->denegado($this->getJson("/api/organizador/eventos/{$evento->id}/checklist"), 'checklist ajeno');
        $this->denegado($this->postJson("/api/organizador/eventos/{$evento->id}/zonas", ['nombre' => 'Mía', 'precio_base' => 1]), 'crear zona en evento ajeno');
        $this->denegado($this->putJson("/api/organizador/zonas-evento/{$zona->id}", ['precio_base' => 1]), 'editar zona ajena');
        $this->denegado($this->deleteJson("/api/organizador/zonas-evento/{$zona->id}"), 'borrar zona ajena');
        $this->denegado($this->postJson("/api/organizador/eventos/{$evento->id}/publicar"), 'publicar evento ajeno');
        $this->denegado($this->getJson("/api/organizador/eventos/{$evento->id}/dashboard"), 'dashboard de evento ajeno');
        $this->denegado($this->getJson("/api/organizador/teatros/{$teatro->id}/layouts"), 'planos de recinto ajeno');
        $this->denegado($this->deleteJson("/api/organizador/teatros/{$teatro->id}"), 'borrar recinto ajeno');
        // Crear un evento sobre el recinto de otro (id en el payload).
        $this->denegado($this->postJson('/api/organizador/eventos', ['teatro_id' => $teatro->id, 'titulo' => 'En tu recinto', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(9)->toDateTimeString()]), 'crear evento en recinto ajeno');

        $this->assertSame('Evento Compra', $evento->fresh()->titulo);
        $this->assertSame(300.0, (float) $zona->fresh()->precio_base);
    }

    public function test_el_listado_del_organizador_solo_trae_lo_suyo(): void
    {
        $r = $this->actingAs($this->b['organizador'])->getJson('/api/organizador/eventos')->assertOk();
        $this->assertSame([$this->b['evento']->id], collect($r->json())->pluck('id')->all());
    }

    public function test_taquillas_cajeros_y_personal_de_otro_organizador_son_inaccesibles(): void
    {
        $caja = Taquilla::create(['teatro_id' => $this->a['teatro']->id, 'nombre' => 'Caja A', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $this->a['organizador']->id, 'taquilla_id' => $caja->id]);
        $puerta = User::factory()->acceso()->create(['organizador_padre_id' => $this->a['organizador']->id]);
        $this->actingAs($this->b['organizador']);

        $this->denegado($this->putJson("/api/organizador/taquillas/{$caja->id}", ['nombre' => 'Mía']), 'editar taquilla ajena');
        $this->denegado($this->postJson('/api/organizador/taquillas', ['teatro_id' => $this->a['teatro']->id, 'nombre' => 'Invasora']), 'crear taquilla en recinto ajeno');
        $this->denegado($this->putJson("/api/organizador/cajeros/{$cajero->id}", ['nombre' => 'Robado']), 'editar cajero ajeno');
        $this->denegado($this->putJson("/api/organizador/cajeros/{$cajero->id}/contrasena", ['contrasena' => 'Nueva#12345', 'contrasena_confirmation' => 'Nueva#12345']), 'restablecer contraseña de cajero ajeno');
        $this->denegado($this->deleteJson("/api/organizador/cajeros/{$cajero->id}"), 'borrar cajero ajeno');
        $this->denegado($this->putJson("/api/organizador/personal-acceso/{$puerta->id}", ['nombre' => 'Robado']), 'editar personal de puerta ajeno');
        $this->denegado($this->putJson("/api/organizador/personal-acceso/{$puerta->id}/contrasena", ['contrasena' => 'Nueva#12345', 'contrasena_confirmation' => 'Nueva#12345']), 'restablecer contraseña de puerta ajena');

        $this->assertSame('Caja A', $caja->fresh()->nombre);
        $this->assertSame([], collect($this->getJson('/api/organizador/cajeros')->json())->pluck('id')->all());
    }

    public function test_un_cliente_no_ve_ni_paga_ordenes_ajenas_ni_marca_notificaciones_ajenas(): void
    {
        $dueno = User::factory()->create();
        $intruso = User::factory()->create();
        $venta = Venta::create(['usuario_id' => $dueno->id, 'evento_id' => $this->a['evento']->id, 'monto_neto' => 300, 'total_comisiones' => 0, 'monto_total' => 300, 'estatus_pago' => 'pendiente', 'metodo_pago' => 'efectivo', 'fecha_venta' => now()]);

        $this->actingAs($intruso)->getJson("/api/ventas/{$venta->id}")->assertForbidden();
        $this->denegado($this->actingAs($intruso)->postJson("/api/ventas/{$venta->id}/simular-pago"), 'simular pago de orden ajena');
        $this->assertSame('pendiente', $venta->fresh()->estatus_pago);
        $this->assertSame([], $this->actingAs($intruso)->getJson('/api/mis-boletos')->json());
        $this->actingAs($dueno)->getJson("/api/ventas/{$venta->id}")->assertOk();

        $dueno->notify(new SolicitudRechazadaNotification(1, 'Motivo de prueba largo'));
        $id = $dueno->notifications()->value('id');
        $this->actingAs($intruso)->postJson("/api/notificaciones/{$id}/leida")->assertNotFound();
        $this->assertNull($dueno->notifications()->first()->read_at);
        $this->assertSame([], $this->actingAs($intruso)->getJson('/api/notificaciones')->json('data'));
    }

    public function test_solicitudes_ajenas_se_comportan_como_inexistentes_para_cliente_y_organizador(): void
    {
        $dueno = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($dueno, [1000], 5, 'cotizada');
        $otro = User::factory()->create();

        foreach ([['getJson', "/api/solicitudes-organizador/{$s->id}"], ['getJson', "/api/solicitudes-organizador/{$s->id}/comentarios"], ['getJson', "/api/solicitudes-organizador/{$s->id}/documentos"],
            ['postJson', "/api/solicitudes-organizador/{$s->id}/declinar-cotizacion"], ['postJson', "/api/solicitudes-organizador/{$s->id}/reportar-pago"],
            ['postJson', "/api/solicitudes-organizador/{$s->id}/comentarios"]] as [$metodo, $url]) {
            foreach ([$otro, $this->a['organizador']] as $quien) {
                $this->denegado($this->actingAs($quien)->{$metodo}($url, $metodo === 'postJson' ? ['cuerpo' => 'hola'] : []), "{$metodo} {$url}");
            }
        }
        $this->assertSame('cotizada', $s->fresh()->estatus);
    }

    public function test_solo_el_admin_dictamina_y_los_demas_roles_reciben_403(): void
    {
        $s = $this->solicitudEnEsperaPago(User::factory()->create(), [null], 5, 'pendiente_cotizacion');
        $rid = $s->recintos->first()->id;
        foreach ([User::factory()->create(), $this->a['organizador'], User::factory()->vendedor()->create(), User::factory()->acceso()->create()] as $u) {
            $this->actingAs($u)->putJson("/api/admin/solicitudes-organizador/{$s->id}/recintos/{$rid}/dictamen", ['decision' => 'aprobado'])->assertForbidden();
            $this->actingAs($u)->putJson("/api/admin/solicitudes-organizador/{$s->id}/aprobar")->assertForbidden();
            $this->actingAs($u)->putJson("/api/admin/solicitudes-organizador/{$s->id}/confirmar-pago")->assertForbidden();
            $this->actingAs($u)->getJson("/api/admin/solicitudes-organizador/{$s->id}")->assertForbidden();
        }
        $this->assertSame('pendiente', $s->recintos()->first()->estatus_revision);
    }

    public function test_cajero_y_puerta_no_cruzan_organizadores_ni_rutas_de_gestion(): void
    {
        $caja = Taquilla::create(['teatro_id' => $this->a['teatro']->id, 'nombre' => 'Caja A', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $this->a['organizador']->id, 'taquilla_id' => $caja->id]);

        // El cajero de A no vende eventos de B (id del evento en el payload).
        $this->denegado($this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $this->b['evento']->id, 'asiento_ids' => [$this->b['asientoIds'][0]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com']), 'cajero vendiendo evento de otro organizador');
        // …ni toca rutas de organizador.
        foreach (['/api/organizador/eventos', '/api/organizador/taquillas', '/api/organizador/dashboard'] as $ruta) {
            $this->actingAs($cajero)->getJson($ruta)->assertForbidden();
        }
        // El personal de puerta no vende ni gestiona.
        $puerta = User::factory()->acceso()->create(['organizador_padre_id' => $this->a['organizador']->id]);
        $this->actingAs($puerta)->postJson('/api/boletos/comprar-pos', ['evento_id' => $this->a['evento']->id, 'asiento_ids' => [$this->a['asientoIds'][0]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'])->assertForbidden();
        $this->actingAs($puerta)->getJson('/api/organizador/eventos')->assertForbidden();
    }

    public function test_el_escaner_de_otro_organizador_no_valida_boletos_ajenos(): void
    {
        $caja = Taquilla::create(['teatro_id' => $this->a['teatro']->id, 'nombre' => 'Caja A', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $this->a['organizador']->id, 'taquilla_id' => $caja->id]);
        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $this->a['evento']->id, 'asiento_ids' => [$this->a['asientoIds'][0]], 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'])->assertCreated();
        $token = Acceso::firstOrFail()->token_qr;

        $puertaB = User::factory()->acceso()->create(['organizador_padre_id' => $this->b['organizador']->id]);
        $this->actingAs($puertaB)->postJson('/api/accesos/validar', ['codigo' => $token])->assertForbidden();
        $this->assertNotSame('usado', Acceso::firstOrFail()->estatus, 'el boleto ajeno no se consumió');
        $this->actingAs($this->b['organizador'])->postJson('/api/accesos/validar', ['codigo' => $token])->assertForbidden();
    }
}
