<?php

namespace Tests\Feature;

use App\Models\Taquilla;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/**
 * Forma exacta de las respuestas que consumirán los composables y vistas de la Fase 4 (useApi y pantallas).
 * Si un campo se renombra o desaparece, esta prueba falla antes que la interfaz.
 */
class ContratoApiFase2Test extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, FlujoLegalSolicitud, RefreshDatabase;

    private const SOLICITUD = [
        'id', 'tipo_solicitud', 'estatus', 'created_at', 'solicitante' => ['id', 'nombre', 'correo', 'rol', 'estatus_organizador'],
        'razon_social', 'rfc', 'regimen_fiscal', 'domicilio_fiscal', 'codigo_postal_fiscal', 'representante_legal', 'telefono_contacto',
        'correo_facturacion', 'descripcion', 'monto_anual_cotizado', 'iva', 'total_con_iva', 'comision_por_boleto_cotizada', 'comision_porcentaje', 'meses_contrato', 'datos_bancarios', 'referencia_pago',
        'notas_cotizacion', 'cotizada_at', 'cotizacion_vigente_hasta', 'cotizacion_vencida', 'aceptada_cliente_at',
        'datos_bancarios_pago', 'pago_reportado_at', 'pago_confirmado_at', 'motivo_rechazo', 'cerrada_por',
        'resuelta_at', 'sla', 'recintos', 'documentos',
    ];

    public function test_solicitud_admin_y_solicitante(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [28000, 20000]);

        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/solicitudes-organizador')
            ->assertOk()->assertJsonStructure([self::SOLICITUD]);
        $this->actingAs(User::factory()->admin()->create())->getJson("/api/admin/solicitudes-organizador/{$s->id}")
            ->assertOk()->assertJsonStructure(self::SOLICITUD)
            ->assertJsonStructure(['recintos' => [['id', 'nombre', 'ubicacion', 'capacidad_declarada', 'filas', 'columnas', 'tipo_escenario', 'renta_anual_cotizada', 'estatus_revision', 'motivo_rechazo', 'teatro_generado_id']]]);
        $this->actingAs($cliente)->getJson("/api/solicitudes-organizador/{$s->id}")
            ->assertOk()->assertJsonStructure(self::SOLICITUD)->assertJsonStructure(['recintos' => [['layout_json']]]);
    }

    public function test_transiciones_devuelven_mensaje_y_solicitud(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [1000], 5, 'cotizada');

        $this->aceptarFormal($cliente, $s)
            ->assertOk()->assertJsonStructure(['message', 'solicitud' => self::SOLICITUD]);
    }

    public function test_suscripcion_auditoria_usuarios_y_catalogos(): void
    {
        $org = User::factory()->organizador()->conSuscripcion(12)->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($org)->getJson('/api/suscripcion')->assertOk()
            ->assertJsonStructure(['data' => ['id', 'monto_anual', 'comision_por_boleto', 'vigente_desde', 'vigente_hasta', 'estatus', 'dias_restantes', 'recintos']]);
        $this->actingAs($admin)->getJson('/api/admin/auditoria')->assertOk()
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
        $this->actingAs($admin)->getJson('/api/admin/usuarios')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'nombre', 'correo', 'telefono', 'rol', 'estatus_organizador', 'correo_verificado', 'organizador_padre_id', 'taquilla', 'created_at']], 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
        $this->actingAs($admin)->getJson('/api/admin/usuarios/resumen')->assertOk()
            ->assertJsonStructure(['total', 'por_rol' => ['admin', 'organizador', 'cliente', 'vendedor', 'acceso'], 'organizadores' => ['ninguno', 'pendiente', 'aprobado', 'rechazado'], 'recintos_activos', 'eventos_auditoria_hoy']);
        $this->getJson('/api/catalogos')->assertOk()
            ->assertJsonStructure(['categorias' => [['valor', 'etiqueta']], 'categorias_auditoria' => [['valor', 'etiqueta']], 'regimenes_fiscales' => [['clave', 'descripcion']], 'usos_cfdi' => [['clave', 'descripcion']], 'metodos_pago_online', 'limites' => ['max_boletos_por_orden', 'minutos_reserva']]);
    }

    public function test_perfil_fiscal_checklist_personal_y_pos(): void
    {
        $cliente = User::factory()->create();
        $this->actingAs($cliente)->getJson('/api/perfil/datos-fiscales')->assertOk()->assertJsonStructure(['data']);
        $this->actingAs($cliente)->putJson('/api/perfil/datos-fiscales', ['rfc' => 'XAXX010101000', 'razon_social' => 'X', 'regimen_fiscal' => '605', 'codigo_postal' => '06000', 'uso_cfdi' => 'G03'])
            ->assertOk()->assertJsonStructure(['message', 'data' => ['rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal', 'uso_cfdi', 'correo_facturacion']]);

        $r = $this->crearEventoVendible(1, 3);
        $org = $r['organizador'];
        $this->actingAs($org)->getJson("/api/organizador/eventos/{$r['evento']->id}/checklist")->assertOk()
            ->assertJsonStructure(['publicable', 'items' => [['clave', 'titulo', 'ok', 'detalle']]]);

        $this->actingAs($org)->postJson('/api/organizador/personal-acceso', ['nombre' => 'Laura Puerta', 'correo' => 'l@p.mx'])->assertCreated()
            ->assertJsonStructure(['id', 'nombre', 'correo', 'activo', 'organizador_padre_id', 'password_inicial']);
        $this->actingAs($org)->getJson('/api/organizador/personal-acceso')->assertOk()->assertJsonStructure([['id', 'nombre', 'correo', 'activo', 'organizador_padre_id']]);

        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja 1']);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $org->id, 'taquilla_id' => $caja->id]);
        $this->actingAs($cajero)->getJson('/api/pos/contexto')->assertOk()
            ->assertJsonStructure(['taquilla' => ['id', 'nombre', 'activa', 'recinto' => ['id', 'nombre']], 'organizador_id',
                'eventos' => [['id', 'titulo', 'categoria', 'imagen_url', 'fecha_hora', 'recinto' => ['id', 'nombre', 'ubicacion'], 'disponibles', 'precio_desde', 'en_recinto_de_taquilla']]]);
    }

    // ───────── Formato de errores que useApi normaliza ─────────

    public function test_401_403_y_422_traen_message_y_422_trae_errors(): void
    {
        $this->getJson('/api/suscripcion')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->actingAs(User::factory()->create())->getJson('/api/admin/usuarios')->assertForbidden()->assertJsonStructure(['message']);
        $this->actingAs(User::factory()->create())->putJson('/api/perfil/datos-fiscales', [])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['rfc']]);
        // Una Policy que niega también responde 403 con `message` en español (no la frase en inglés del framework).
        $r = $this->crearEventoVendible(1, 3);
        $this->actingAs(User::factory()->organizador()->create())->postJson("/api/organizador/layouts/{$r['evento']->layout_id}/clonar")
            ->assertForbidden()->assertJsonStructure(['message']);
        $this->actingAs(User::factory()->organizador()->create())->postJson('/api/organizador/teatros', ['nombre' => 'X'])
            ->assertForbidden()->assertJsonPath('message', fn ($m) => ! str_contains($m, 'This action'));
    }

    public function test_429_trae_message_y_cabecera_retry_after(): void
    {
        $ultimo = null;
        for ($i = 0; $i < 6; $i++) {
            $ultimo = $this->postJson('/api/verificar-codigo', []);
        }
        $ultimo->assertStatus(429)->assertJsonStructure(['message']);
        $this->assertNotNull($ultimo->headers->get('Retry-After'));
    }
}
