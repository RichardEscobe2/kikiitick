<?php

namespace Tests\Feature;

use App\Mail\OrganizadorAprobadoMail;
use App\Models\Asiento;
use App\Models\LayoutRecinto;
use App\Models\SolicitudOrganizador;
use App\Models\Teatro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/**
 * Contratación SaaS (renta anual por recinto): solicitud con datos fiscales y N recintos con plano,
 * cotización → aceptación → contrato/pago → aprobación selectiva que materializa los recintos, y
 * bloqueo de la creación libre de recintos por parte de un organizador.
 */
class SolicitudOrganizadorTest extends TestCase
{
    use FlujoLegalSolicitud, RefreshDatabase;

    private const NOMBRES = ['Recinto Alfa', 'Recinto Beta', 'Recinto Gamma', 'Recinto Delta', 'Recinto Epsilon'];

    /** Recinto sin plano dibujado: lo genera LayoutGeneratorService (3 filas × 4 asientos → rejilla 4×4 con escenario). */
    private function recinto(int $i = 0, array $extra = []): array
    {
        return array_merge([
            'nombre' => self::NOMBRES[$i], 'ubicacion' => 'Av. Reforma 100, CDMX', 'capacidad_declarada' => 100,
            'tipo_escenario' => 'frontal', 'filas' => 3, 'columnas' => 4,
        ], $extra);
    }

    private function payload(int $recintos = 1, array $overrides = []): array
    {
        return array_merge([
            'razon_social' => 'Producciones Escénicas SA de CV',
            'rfc' => 'PES010101AB1',
            'regimen_fiscal' => '601 General de Ley Personas Morales',
            'domicilio_fiscal' => 'Av. Insurgentes Sur 1000, Col. Del Valle, CDMX',
            'codigo_postal_fiscal' => '03100',
            'representante_legal' => 'María Fernanda López',
            'telefono_contacto' => '5512345678',
            'correo_facturacion' => 'facturacion@producciones.mx',
            'descripcion' => 'Conciertos y obras de teatro.',
            'recintos' => array_map(fn ($i) => $this->recinto($i), range(0, $recintos - 1)),
        ], $overrides);
    }

    /** @param  list<int>  $rechazados  recintos que el admin rechaza en la revisión (RN-30); el resto se aprueba y se cotiza */
    private function cotizar(SolicitudOrganizador $s, User $admin, array $rechazados = []): void
    {
        $this->dictaminarTodos($s, $rechazados);
        // 120,000 repartidos en partes iguales entre los recintos APROBADOS (la última pieza absorbe el residuo).
        $ids = $s->recintos()->where('estatus_revision', 'aprobado')->orderBy('id')->pluck('id');
        $parte = intdiv(120000, $ids->count());
        $rentas = $ids->mapWithKeys(fn ($id, $i) => [$id => $i === $ids->count() - 1 ? 120000 - $parte * ($ids->count() - 1) : $parte])->all();

        $this->verificarRequeridos($s);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$s->id}/cotizar", $this->payloadCotizacion($rentas, ['comision_porcentaje' => 10.5, 'notas_cotizacion' => 'Renta anual por 3 recintos.']))->assertOk()->assertJsonPath('solicitud.estatus', 'cotizada');
    }

    private function confirmarPago(int $id, User $admin): void
    {
        $this->verificarIdentificacion($id);   // RN-28: el admin verifica la identificación antes de confirmar el pago
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/confirmar-pago")->assertOk();
    }

    // ───────────── Envío de la solicitud ─────────────

    public function test_invitado_no_puede_solicitar(): void
    {
        $this->postJson('/api/solicitud-organizador', $this->payload())->assertStatus(401);
    }

    public function test_cliente_envia_solicitud_con_datos_fiscales_y_multiples_recintos_con_matriz(): void
    {
        $cliente = User::factory()->create();
        $dibujado = $this->recinto(1, [
            'tipo_escenario' => 'frontal', 'filas' => 2, 'columnas' => 3,
            'layout_json' => [
                ['fila' => 0, 'columna' => 0, 'tipo' => 'vacio'], ['fila' => 0, 'columna' => 1, 'tipo' => 'escenario'], ['fila' => 0, 'columna' => 2, 'tipo' => 'vacio'],
                ['fila' => 1, 'columna' => 0, 'tipo' => 'asiento'], ['fila' => 1, 'columna' => 1, 'tipo' => 'pasillo'], ['fila' => 1, 'columna' => 2, 'tipo' => 'asiento'],
            ],
        ]);
        $payload = $this->payload(1);
        $payload['recintos'][] = $dibujado;

        $res = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $payload)->assertCreated()
            ->assertJsonPath('solicitud.estatus', 'pendiente_cotizacion')
            ->assertJsonPath('solicitud.tipo_solicitud', 'alta_organizador')
            ->assertJsonPath('solicitud.rfc', 'PES010101AB1')
            ->assertJsonPath('usuario.estatus_organizador', 'pendiente')
            ->assertJsonCount(2, 'solicitud.recintos');

        $solicitud = SolicitudOrganizador::findOrFail($res->json('solicitud.id'));
        $this->assertSame('cliente', $cliente->fresh()->rol);
        $this->assertSame(0, Teatro::count(), 'Enviar la solicitud no crea recintos');

        $generado = $solicitud->recintos[0];   // sin plano dibujado: lo generó LayoutGeneratorService (escenario + 3 filas)
        $this->assertSame([4, 4, 'pendiente'], [$generado->filas, $generado->columnas, $generado->estatus_revision]);
        $this->assertCount(16, $generado->layout_json);
        $this->assertSame(12, collect($generado->layout_json)->where('tipo', 'asiento')->count());

        $this->assertCount(6, $solicitud->recintos[1]->layout_json);      // el plano dibujado se conserva tal cual
        $this->assertSame('pasillo', $solicitud->recintos[1]->layout_json[4]['tipo']);
    }

    public function test_guarda_la_constancia_fiscal_y_la_identificacion(): void
    {
        Storage::fake('local');
        $cliente = User::factory()->create();

        $res = $this->actingAs($cliente)->post('/api/solicitud-organizador', array_merge($this->payload(), [
            'constancia_fiscal' => UploadedFile::fake()->createWithContent('constancia.pdf', str_pad("%PDF-1.4\n", 100 * 1024, ' ')),
            'identificacion_oficial' => UploadedFile::fake()->image('ine.png', 100, 100),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $s = SolicitudOrganizador::findOrFail($res->json('solicitud.id'));
        $docs = $s->documentos()->orderBy('tipo')->get();
        $this->assertSame(['constancia_fiscal', 'identificacion_oficial'], $docs->pluck('tipo')->all());
        foreach ($docs as $doc) {
            Storage::disk('local')->assertExists($doc->ruta);
            $this->assertSame($cliente->id, $doc->subido_por);
        }
        $this->assertSame('constancia.pdf', $docs[0]->nombre_original);
        $this->assertArrayNotHasKey('ruta', $res->json('solicitud'), 'las rutas internas no se exponen al solicitante');
        $this->assertCount(2, $res->json('solicitud.documentos'));
        $this->assertArrayNotHasKey('ruta', $res->json('solicitud.documentos.0'));
    }

    public function test_campos_fiscales_y_recintos_son_obligatorios(): void
    {
        $cliente = User::factory()->create();

        $this->actingAs($cliente)->postJson('/api/solicitud-organizador', [])->assertStatus(422)
            ->assertJsonValidationErrors(['razon_social', 'rfc', 'regimen_fiscal', 'domicilio_fiscal', 'codigo_postal_fiscal',
                'representante_legal', 'telefono_contacto', 'correo_facturacion', 'recintos'])
            ->assertJsonMissingValidationErrors(['descripcion', 'constancia_fiscal', 'identificacion_oficial']);
    }

    public function test_valida_el_formato_fiscal_y_los_datos_de_cada_recinto(): void
    {
        $cliente = User::factory()->create();

        $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload(1, [
            'rfc' => 'corto', 'codigo_postal_fiscal' => '123', 'telefono_contacto' => 'llamame', 'correo_facturacion' => 'no-es-correo',
            'representante_legal' => 'Juan 123',
            'recintos' => [$this->recinto(0, ['nombre' => 'Recinto 2', 'capacidad_declarada' => 0, 'tipo_escenario' => 'circular', 'filas' => 0])],
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'rfc', 'codigo_postal_fiscal', 'telefono_contacto', 'correo_facturacion', 'representante_legal',
            'recintos.0.nombre', 'recintos.0.capacidad_declarada', 'recintos.0.tipo_escenario', 'recintos.0.filas',
        ]);

        $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload(1, [
            'recintos' => [$this->recinto(0, ['nombre' => 'Teatro Ñandú Álvarez'])],
        ]))->assertCreated();
    }

    public function test_rechaza_un_plano_que_excede_el_aforo_declarado_y_no_crea_nada(): void
    {
        $cliente = User::factory()->create();

        $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload(1, [
            'recintos' => [$this->recinto(0, ['capacidad_declarada' => 5])],   // el plano generado tiene 12 butacas
        ]))->assertStatus(422)->assertJsonValidationErrors(['recintos.0.layout_json']);

        $this->assertDatabaseCount('solicitudes_organizador', 0);
        $this->assertSame('ninguno', $cliente->fresh()->estatus_organizador);
    }

    public function test_no_permite_abrir_otra_solicitud_mientras_hay_una_en_proceso(): void
    {
        $cliente = User::factory()->create();
        $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload())->assertCreated();

        $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload())->assertStatus(409);
        $this->assertDatabaseCount('solicitudes_organizador', 1);
    }

    public function test_solo_clientes_y_organizadores_aprobados_pueden_solicitar(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->create(['rol' => 'vendedor']),
            User::factory()->organizador()->estatusOrganizador('pendiente')->create()] as $u) {
            $this->actingAs($u)->postJson('/api/solicitud-organizador', $this->payload())->assertStatus(403);
        }
    }

    // ───────────── Flujo completo de estados ─────────────

    public function test_flujo_completo_cotizada_en_espera_pago_y_aprobacion_selectiva_de_3_de_4_recintos(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $cliente = User::factory()->create();

        $id = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload(4))->assertCreated()->json('solicitud.id');
        $s = SolicitudOrganizador::findOrFail($id);
        $this->assertSame('pendiente_cotizacion', $s->estatus);

        // 1. El admin dictamina (rechaza el 4.º recinto) y cotiza SOLO los aprobados.
        $ids = $s->recintos()->orderBy('id')->pluck('id')->all();
        $this->cotizar($s, $admin, [$ids[3]]);
        $s->refresh();
        $this->assertEquals(120000, $s->monto_anual_cotizado);
        $this->assertEquals(10.5, $s->comision_porcentaje);
        $this->assertSame(12, (int) $s->meses_contrato);
        $this->assertNotNull($s->cotizada_at);

        // 2. El solicitante ve la cotización y la acepta → en espera de pago.
        $this->actingAs($cliente)->getJson("/api/solicitudes-organizador/{$id}")->assertOk()->assertJsonPath('estatus', 'cotizada');
        $this->aceptarFormal($cliente, $id)
            ->assertOk()->assertJsonPath('solicitud.estatus', 'en_espera_pago');
        $this->assertNotNull($s->fresh()->aceptada_cliente_at);

        // 3. El admin registra datos de pago y contrato mientras se firma.
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/contrato", [
            'datos_bancarios_pago' => 'BBVA CLABE 012345678901234567',
        ])->assertOk()->assertJsonPath('solicitud.estatus', 'en_espera_pago');

        // 4. El admin confirma la transferencia y aprueba de forma selectiva: 3 de los 4 recintos.
        $this->confirmarPago($id, $admin);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar")->assertOk()->assertJsonPath('solicitud.estatus', 'aprobada');

        $cliente->refresh();
        $this->assertSame(['organizador', 'aprobado'], [$cliente->rol, $cliente->estatus_organizador]);

        // Materialización: teatros + layouts_recinto + asientos reales para los 3 aprobados.
        $this->assertSame(3, Teatro::where('usuario_id', $cliente->id)->count());
        foreach (array_slice($ids, 0, 3) as $rid) {
            $r = $s->recintos()->findOrFail($rid);
            $this->assertSame('aprobado', $r->estatus_revision);
            $teatro = Teatro::findOrFail($r->teatro_generado_id);
            $this->assertSame([$r->nombre, 100], [$teatro->nombre, $teatro->capacidad_total]);
            $layout = LayoutRecinto::findOrFail($teatro->layout_activo_id);
            $this->assertSame(['publicado', 1, 4, 4], [$layout->estado, $layout->version, $layout->filas, $layout->columnas]);
            $this->assertSame(16, Asiento::where('layout_id', $layout->id)->count());
            $this->assertSame(12, Asiento::where('layout_id', $layout->id)->where('tipo', 'asiento')->count());
        }
        $rechazado = $s->recintos()->findOrFail($ids[3]);
        $this->assertSame(['rechazado', 'Aforo no conforme', null], [$rechazado->estatus_revision, $rechazado->motivo_rechazo, $rechazado->teatro_generado_id]);
        $this->assertSame(3, LayoutRecinto::count());

        Mail::assertQueued(OrganizadorAprobadoMail::class, 1);

        // Ya organizador, opera solo lo que le asignaron.
        $this->actingAs($cliente->fresh())->getJson('/api/organizador/teatros')->assertOk()->assertJsonCount(3);
    }

    public function test_el_cliente_declina_la_cotizacion_y_conserva_el_rol_cliente(): void
    {
        $admin = User::factory()->admin()->create();
        $cliente = User::factory()->create();
        $id = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload(2))->json('solicitud.id');
        $this->cotizar(SolicitudOrganizador::findOrFail($id), $admin);

        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$id}/declinar-cotizacion", ['motivo' => 'Fuera de presupuesto.'])
            ->assertOk()->assertJsonPath('solicitud.estatus', 'rechazada');

        $s = SolicitudOrganizador::findOrFail($id);
        $this->assertSame('Fuera de presupuesto.', $s->motivo_rechazo);
        $this->assertSame(2, $s->recintos()->where('estatus_revision', 'rechazado')->count());
        $cliente->refresh();
        $this->assertSame(['cliente', 'rechazado'], [$cliente->rol, $cliente->estatus_organizador]);
        $this->assertSame(0, Teatro::count());

        // Puede volver a intentarlo con una solicitud nueva (el histórico se conserva).
        $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload())->assertCreated();
        $this->assertSame(2, SolicitudOrganizador::where('usuario_id', $cliente->id)->count());
    }

    public function test_el_admin_puede_rechazar_la_solicitud_y_el_cliente_sigue_siendo_cliente(): void
    {
        $admin = User::factory()->admin()->create();
        $cliente = User::factory()->create();
        $id = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload())->json('solicitud.id');

        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/rechazar", ['motivo' => 'Documentos ilegibles.'])
            ->assertOk()->assertJsonPath('solicitud.estatus', 'rechazada');

        $this->assertSame(['cliente', 'rechazado'], [$cliente->fresh()->rol, $cliente->fresh()->estatus_organizador]);
        $this->assertSame(0, Teatro::count());
    }

    public function test_transiciones_invalidas_se_rechazan_con_409_y_la_aprobacion_exige_recintos_validos(): void
    {
        $admin = User::factory()->admin()->create();
        $cliente = User::factory()->create();
        $id = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload(2))->json('solicitud.id');
        $s = SolicitudOrganizador::findOrFail($id);
        $rid = $s->recintos()->value('id');

        // Sin cotizar no se puede aceptar ni aprobar.
        $this->aceptarFormal($cliente, $id)->assertStatus(409);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar")->assertStatus(409);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/contrato", ['datos_bancarios_pago' => 'BBVA CLABE 012345678901234567'])->assertStatus(409);

        // La cotización exige montos válidos.
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/cotizar", ['rentas_por_recinto' => [$rid => 0], 'comision_porcentaje' => -1])
            ->assertStatus(422)->assertJsonValidationErrors(['rentas_por_recinto.'.$rid, 'comision_porcentaje']);

        $this->cotizar($s, $admin);
        $this->aceptarFormal($cliente, $id)->assertOk();

        // Aprobación: exige el pago confirmado, al menos un recinto y solo de esta solicitud.
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar")->assertStatus(409);
        $this->confirmarPago($id, $admin);
        // RN-30: con un recinto sin dictaminar no se aprueba, y sin ninguno aprobado tampoco.
        $s->recintos()->update(['estatus_revision' => 'pendiente']);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar")->assertStatus(422);
        $s->recintos()->update(['estatus_revision' => 'rechazado']);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar")->assertStatus(422);
        $this->assertSame(0, Teatro::count());
        $s->recintos()->update(['estatus_revision' => 'aprobado']);

        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar")->assertOk();
        // Una solicitud aprobada ya no se puede volver a aprobar ni rechazar.
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar")->assertStatus(409);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/rechazar", ['motivo' => 'Ya estaba aprobada la solicitud.'])->assertStatus(409);
        $this->assertSame(2, Teatro::count(), 'se materializan los dos recintos aprobados en la revisión');
    }

    public function test_solo_el_admin_gestiona_cotizaciones_y_solo_el_dueno_ve_su_solicitud(): void
    {
        $cliente = User::factory()->create();
        $otro = User::factory()->create();
        $id = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload())->json('solicitud.id');

        foreach (['cotizar', 'contrato', 'aprobar', 'rechazar'] as $accion) {
            $this->actingAs($cliente)->putJson("/api/admin/solicitudes-organizador/{$id}/{$accion}")->assertStatus(403);
        }
        $this->actingAs($cliente)->getJson('/api/admin/solicitudes-organizador')->assertStatus(403);

        $this->actingAs($otro)->getJson("/api/solicitudes-organizador/{$id}")->assertNotFound();
        $this->actingAs($otro)->postJson("/api/solicitudes-organizador/{$id}/aceptar-cotizacion")->assertNotFound();
        $this->actingAs($otro)->getJson('/api/solicitudes-organizador')->assertOk()->assertJsonCount(0);
        $this->actingAs($cliente)->getJson('/api/solicitudes-organizador')->assertOk()->assertJsonCount(1);
    }

    public function test_el_admin_lista_y_filtra_las_solicitudes_por_estatus(): void
    {
        $admin = User::factory()->admin()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->actingAs($a)->postJson('/api/solicitud-organizador', $this->payload());
        $idB = $this->actingAs($b)->postJson('/api/solicitud-organizador', $this->payload(2))->json('solicitud.id');
        $this->cotizar(SolicitudOrganizador::findOrFail($idB), $admin);

        $this->actingAs($admin)->getJson('/api/admin/solicitudes-organizador')->assertOk()->assertJsonCount(2);
        $this->actingAs($admin)->getJson('/api/admin/solicitudes-organizador?estatus=cotizada')->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.id', $idB)->assertJsonPath('0.solicitante.correo', $b->correo)->assertJsonCount(2, '0.recintos');
        $this->actingAs($admin)->getJson("/api/admin/solicitudes-organizador/{$idB}?plano=1")->assertOk()->assertJsonPath('recintos.0.layout_json.0.tipo', 'vacio');
    }

    // ───────────── Ampliación de recintos y bloqueo de creación libre ─────────────

    public function test_un_organizador_aprobado_amplia_sus_recintos_reutilizando_sus_datos_fiscales(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $cliente = User::factory()->create();
        $id1 = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', $this->payload())->json('solicitud.id');
        $this->cotizar(SolicitudOrganizador::findOrFail($id1), $admin);
        $this->aceptarFormal($cliente, $id1);
        $this->confirmarPago($id1, $admin);
        $rid = SolicitudOrganizador::findOrFail($id1)->recintos()->value('id');
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id1}/aprobar")->assertOk();
        $this->assertSame(1, Teatro::where('usuario_id', $cliente->id)->count());

        // Ampliación: sin datos fiscales (se reutilizan los aprobados), con 2 recintos nuevos.
        $res = $this->actingAs($cliente->fresh())->postJson('/api/solicitud-organizador', [
            'recintos' => [$this->recinto(1), $this->recinto(2)],
        ])->assertCreated()->assertJsonPath('solicitud.tipo_solicitud', 'ampliacion_recintos')->assertJsonPath('solicitud.rfc', 'PES010101AB1');
        $id2 = $res->json('solicitud.id');

        // Mientras se tramita sigue operando con normalidad.
        $this->assertSame(['organizador', 'aprobado'], [$cliente->fresh()->rol, $cliente->fresh()->estatus_organizador]);
        $this->actingAs($cliente->fresh())->getJson('/api/organizador/teatros')->assertOk()->assertJsonCount(1);

        $this->cotizar(SolicitudOrganizador::findOrFail($id2), $admin);
        $this->aceptarFormal($cliente, $id2)->assertOk();
        $this->confirmarPago($id2, $admin);
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id2}/aprobar")->assertOk();

        $this->assertSame(3, Teatro::where('usuario_id', $cliente->id)->count());
        Mail::assertQueued(OrganizadorAprobadoMail::class, 1);   // el correo de bienvenida solo se envía al promover
    }

    public function test_un_organizador_no_puede_crear_recintos_directamente(): void
    {
        $org = User::factory()->organizador()->create();

        $this->actingAs($org)->postJson('/api/organizador/teatros', [
            'nombre' => 'Foro Libre', 'ubicacion' => 'CDMX', 'capacidad_total' => 100,
            'filas_totales' => 3, 'asientos_por_fila' => 4, 'pasillos_slots' => [], 'posicion_escenario' => 'arriba',
        ])->assertStatus(403);

        $this->assertSame(0, Teatro::count());
    }

    public function test_el_admin_conserva_el_alta_directa_de_recintos(): void
    {
        $this->actingAs(User::factory()->admin()->create())->postJson('/api/organizador/teatros', [
            'nombre' => 'Foro Admin', 'ubicacion' => 'CDMX', 'capacidad_total' => 100,
            'filas_totales' => 3, 'asientos_por_fila' => 4, 'pasillos_slots' => [], 'posicion_escenario' => 'arriba',
        ])->assertCreated();
    }

    // ───────────── Registro directo de organizador ─────────────

    public function test_el_registro_de_organizador_crea_cuenta_cliente_y_solicitud_sin_recintos(): void
    {
        Mail::fake();
        $res = $this->postJson('/api/registro-organizador', array_merge($this->payload(2), [
            'nombre' => 'Laura Pérez', 'correo' => 'laura@producciones.mx', 'contrasena' => 'Secreta#123',
        ]))->assertCreated();

        $u = User::where('correo', 'laura@producciones.mx')->firstOrFail();
        $this->assertSame(['cliente', 'pendiente'], [$u->rol, $u->estatus_organizador]);
        $this->assertSame('pendiente_cotizacion', $u->solicitudOrganizador->estatus);
        $this->assertCount(2, $u->solicitudOrganizador->recintos);
        $this->assertSame(0, Teatro::count());
        $this->assertNull($u->correo_verificado_at);
        $this->assertSame($u->id, $res->json('user.id'));
    }

    public function test_el_registro_de_organizador_con_plano_invalido_no_deja_cuenta_huerfana(): void
    {
        $this->postJson('/api/registro-organizador', array_merge($this->payload(1, [
            'recintos' => [$this->recinto(0, ['capacidad_declarada' => 2])],
        ]), ['nombre' => 'Laura Pérez', 'correo' => 'laura@producciones.mx', 'contrasena' => 'Secreta#123']))->assertStatus(422);

        $this->assertDatabaseMissing('usuarios', ['correo' => 'laura@producciones.mx']);
        $this->assertDatabaseCount('solicitudes_organizador', 0);
    }
}
