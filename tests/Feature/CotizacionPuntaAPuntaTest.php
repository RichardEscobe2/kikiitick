<?php

namespace Tests\Feature;

use App\Enums\TipoDocumento;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\Suscripcion;
use App\Models\Teatro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FlujoLegalSolicitud;
use Tests\TestCase;

/**
 * Contratación B2B completa usando SOLO la API: solicitud → expediente → dictamen → cotización → aceptación firmada →
 * pago → aprobación. En MariaDB, aceptar fallaba porque el ENUM `solicitud_documentos.tipo` no admitía `firma_digital`.
 */
class CotizacionPuntaAPuntaTest extends TestCase
{
    use FlujoLegalSolicitud, RefreshDatabase;

    private function pdf(string $nombre): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, str_pad("%PDF-1.4\n", 60 * 1024, ' '));
    }

    public function test_de_la_solicitud_a_la_aprobacion_pasando_por_la_aceptacion_de_la_cotizacion(): void
    {
        Storage::fake('local');
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $cliente = User::factory()->create();

        $id = $this->actingAs($cliente)->postJson('/api/solicitud-organizador', [
            'razon_social' => 'Producciones Escénicas SA de CV', 'rfc' => 'PES010101AB1',
            'regimen_fiscal' => '601 General de Ley Personas Morales', 'domicilio_fiscal' => 'Av. Insurgentes Sur 1000, CDMX',
            'codigo_postal_fiscal' => '03100', 'representante_legal' => 'María Fernanda López', 'telefono_contacto' => '5512345678',
            'correo_facturacion' => 'facturacion@producciones.mx', 'descripcion' => 'Conciertos.',
            'recintos' => [['nombre' => 'Recinto Alfa', 'ubicacion' => 'Av. Reforma 100, CDMX', 'capacidad_declarada' => 100, 'tipo_escenario' => 'frontal', 'filas' => 3, 'columnas' => 4]],
        ])->assertCreated()->json('solicitud.id');

        foreach (['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva'] as $tipo) {
            $doc = $this->actingAs($cliente)->post("/api/solicitudes-organizador/{$id}/documentos", ['tipo' => $tipo, 'archivo' => $this->pdf("{$tipo}.pdf")], ['Accept' => 'application/json'])
                ->assertCreated()->json('documento.id');
            $this->actingAs($admin)->putJson("/api/admin/solicitud-documentos/{$doc}/verificar")->assertOk();
        }

        $recinto = SolicitudOrganizador::findOrFail($id)->recintos()->value('id');
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/recintos/{$recinto}/dictamen", ['decision' => 'aprobado'])->assertOk();
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/cotizar", $this->payloadCotizacion([$recinto => 28000]))
            ->assertOk()->assertJsonPath('solicitud.estatus', 'cotizada');

        $this->actingAs($cliente)->post("/api/solicitudes-organizador/{$id}/aceptar-cotizacion", [
            'acepta_terminos' => '1', 'firma' => UploadedFile::fake()->image('firma.png', 300, 120),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('solicitud.estatus', 'en_espera_pago');
        $this->assertSame(1, SolicitudDocumento::where('solicitud_id', $id)->where('tipo', 'firma_digital')->count());

        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$id}/reportar-pago", ['referencia' => 'SPEI 1'])->assertOk();
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/confirmar-pago")->assertOk();
        $this->actingAs($admin)->putJson("/api/admin/solicitudes-organizador/{$id}/aprobar", ['recintos_aprobados' => [$recinto]])->assertOk();

        $this->assertSame('organizador', $cliente->fresh()->rol);
        $this->assertSame([1, 1], [Teatro::count(), Suscripcion::count()]);
    }

    /** Todo valor del enum de la aplicación tiene que caber en la columna: así no vuelve a pasar con un tipo nuevo. */
    public function test_la_columna_admite_todos_los_tipos_de_documento_del_enum(): void
    {
        $cliente = User::factory()->create();
        $s = SolicitudOrganizador::create(['usuario_id' => $cliente->id, 'tipo_solicitud' => 'alta_organizador', 'estatus' => 'pendiente_cotizacion', 'razon_social' => 'X', 'rfc' => 'XXX010101AB1', 'telefono_contacto' => '5500000000']);

        foreach (TipoDocumento::cases() as $tipo) {
            $this->documentoDe($s, $tipo->value);
        }

        $this->assertEqualsCanonicalizing(TipoDocumento::values(), SolicitudDocumento::where('solicitud_id', $s->id)->pluck('tipo')->all());
    }
}
