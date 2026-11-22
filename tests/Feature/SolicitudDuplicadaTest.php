<?php

namespace Tests\Feature;

use App\Models\SolicitudOrganizador;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** RN-25 · F2-07: un usuario no puede tener dos solicitudes B2B abiertas; el servidor es la autoridad. */
class SolicitudDuplicadaTest extends TestCase
{
    use CreaSolicitudesSaaS, RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge([
            'razon_social' => 'Producciones Escénicas SA de CV', 'rfc' => 'PES010101AB1', 'regimen_fiscal' => '601 General de Ley Personas Morales',
            'domicilio_fiscal' => 'Av. Insurgentes Sur 1000, CDMX', 'codigo_postal_fiscal' => '03100', 'representante_legal' => 'María Fernanda López',
            'telefono_contacto' => '5512345678', 'correo_facturacion' => 'facturacion@producciones.mx', 'descripcion' => 'Conciertos.',
            'recintos' => [['nombre' => 'Recinto Alfa', 'ubicacion' => 'Reforma 100, CDMX', 'capacidad_declarada' => 100, 'tipo_escenario' => 'frontal', 'filas' => 3, 'columnas' => 4]],
        ], $extra);
    }

    private function cliente(): User
    {
        return User::factory()->create(['rol' => 'cliente', 'correo_verificado_at' => now()]);
    }

    public function test_con_una_solicitud_abierta_otro_envio_es_409_e_indica_cual(): void
    {
        $c = $this->cliente();
        $primera = $this->actingAs($c)->postJson('/api/solicitud-organizador', $this->payload())->assertCreated()->json('solicitud.id');

        $this->actingAs($c)->postJson('/api/solicitud-organizador', $this->payload())
            ->assertStatus(409)->assertJsonPath('solicitud_id', $primera)->assertJsonPath('estatus', 'pendiente_cotizacion');
        $this->assertSame(1, SolicitudOrganizador::where('usuario_id', $c->id)->count());
    }

    public function test_dos_envios_consecutivos_del_mismo_usuario_crean_exactamente_una(): void
    {
        $c = $this->cliente();

        $a = $this->actingAs($c)->postJson('/api/solicitud-organizador', $this->payload());
        $b = $this->actingAs($c)->postJson('/api/solicitud-organizador', $this->payload());

        $this->assertSame([201, 409], [$a->status(), $b->status()]);
        $this->assertSame(1, SolicitudOrganizador::where('usuario_id', $c->id)->count());
    }

    public function test_tras_un_rechazo_se_puede_enviar_otra(): void
    {
        $c = $this->cliente();
        $s = $this->actingAs($c)->postJson('/api/solicitud-organizador', $this->payload())->assertCreated()->json('solicitud.id');
        SolicitudOrganizador::whereKey($s)->update(['estatus' => 'rechazada', 'motivo_rechazo' => 'Documentos ilegibles']);

        $this->actingAs($c->fresh())->postJson('/api/solicitud-organizador', $this->payload())->assertCreated();
    }

    public function test_un_organizador_aprobado_sin_abiertas_puede_ampliar_pero_con_una_ampliacion_abierta_no(): void
    {
        $org = User::factory()->create(['rol' => 'organizador', 'estatus_organizador' => 'aprobado', 'correo_verificado_at' => now()]);
        $this->solicitudEnEsperaPago($org, [10000], estatus: 'aprobada');
        $ampliacion = ['razon_social' => null, 'rfc' => null, 'regimen_fiscal' => null, 'domicilio_fiscal' => null, 'codigo_postal_fiscal' => null, 'representante_legal' => null, 'telefono_contacto' => null, 'correo_facturacion' => null];

        $this->actingAs($org)->postJson('/api/solicitud-organizador', $this->payload($ampliacion))->assertCreated()->assertJsonPath('solicitud.tipo_solicitud', 'ampliacion_recintos');
        $this->actingAs($org)->postJson('/api/solicitud-organizador', $this->payload($ampliacion))->assertStatus(409);
    }

    public function test_vigente_devuelve_la_propia_solicitud_abierta_y_nunca_la_ajena(): void
    {
        $c = $this->cliente();
        $otro = $this->cliente();
        $this->actingAs($c)->getJson('/api/solicitudes-organizador/vigente')->assertOk()->assertExactJson(['data' => null]);

        $propia = $this->actingAs($c)->postJson('/api/solicitud-organizador', $this->payload())->json('solicitud.id');
        $this->actingAs($c)->getJson('/api/solicitudes-organizador/vigente')->assertOk()
            ->assertJsonPath('data.id', $propia)->assertJsonPath('data.estatus', 'pendiente_cotizacion');

        $this->actingAs($otro)->getJson('/api/solicitudes-organizador/vigente')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_vigente_ignora_las_solicitudes_ya_resueltas(): void
    {
        $c = $this->cliente();
        $s = $this->actingAs($c)->postJson('/api/solicitud-organizador', $this->payload())->json('solicitud.id');
        SolicitudOrganizador::whereKey($s)->update(['estatus' => 'rechazada']);

        $this->actingAs($c)->getJson('/api/solicitudes-organizador/vigente')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_un_invitado_no_consulta_vigente(): void
    {
        $this->getJson('/api/solicitudes-organizador/vigente')->assertUnauthorized();
    }

    public function test_la_ruta_vigente_no_se_confunde_con_el_id_de_una_solicitud(): void
    {
        $this->actingAs($this->cliente())->getJson('/api/solicitudes-organizador/vigente')->assertOk()->assertJsonMissingPath('message');
    }
}
