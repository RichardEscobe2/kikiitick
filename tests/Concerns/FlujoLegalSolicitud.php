<?php

namespace Tests\Concerns;

use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\SolicitudRecinto;
use App\Models\User;
use App\Rules\ClabeInterbancaria;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/** Pasos del ciclo legal B2B (RN-27 y RN-28) para las pruebas: documentos verificados, cotización válida y aceptación formal. */
trait FlujoLegalSolicitud
{
    /** CLABE de prueba con dígito verificador válido. */
    protected function clabeValida(string $base17 = '01218000123456789'): string
    {
        $suma = 0;
        foreach (ClabeInterbancaria::PESOS as $i => $peso) {
            $suma += ((int) $base17[$i] * $peso) % 10;
        }

        return $base17.((10 - ($suma % 10)) % 10);
    }

    /** Cuerpo de cotización válido; `$extra` lo sobrescribe. */
    protected function payloadCotizacion(array $rentas, array $extra = []): array
    {
        return array_merge([
            'rentas_por_recinto' => $rentas, 'comision_porcentaje' => 6, 'meses_contrato' => 12, 'notas_cotizacion' => 'Propuesta 2026',
            'datos_bancarios' => ['banco' => 'BBVA México', 'beneficiario' => 'KikiiTick SA de CV', 'clabe' => $this->clabeValida()],
        ], $extra);
    }

    /** RN-27: deja VERIFICADOS los documentos que exige el tipo de contribuyente de la solicitud. */
    protected function verificarRequeridos(SolicitudOrganizador $s): void
    {
        foreach ($s->tiposRequeridos() as $tipo) {
            $this->documentoDe($s, $tipo->value, 'verificado');
        }
    }

    /** RN-30: el admin dictamina los recintos ANTES de cotizar; por defecto aprueba todos (salvo los ids indicados, que rechaza con motivo). */
    protected function dictaminarTodos(SolicitudOrganizador|int $s, array $rechazar = []): void
    {
        $id = $s instanceof SolicitudOrganizador ? $s->id : $s;
        foreach (SolicitudRecinto::where('solicitud_id', $id)->get() as $r) {
            $rechaza = in_array($r->id, $rechazar, true);
            $r->update(['estatus_revision' => $rechaza ? 'rechazado' : 'aprobado', 'motivo_rechazo' => $rechaza ? 'Aforo no conforme' : null]);
        }
    }

    protected function documentoDe(SolicitudOrganizador $s, string $tipo, string $estatus = 'pendiente'): SolicitudDocumento
    {
        $doc = SolicitudDocumento::firstOrNew(['solicitud_id' => $s->id, 'tipo' => $tipo]);
        $doc->fill([
            'disco' => 'local', 'ruta' => "solicitudes/{$s->id}/{$tipo}.pdf", 'nombre_original' => "{$tipo}.pdf", 'mime' => 'application/pdf',
            'tamano_bytes' => 1000, 'subido_por' => $s->usuario_id, 'estatus' => $estatus,
            'verificado_at' => $estatus === 'verificado' ? now() : null,
        ])->save();

        return $doc;
    }

    /** RN-28: aceptación formal por la API (términos + firma PNG + identificación). */
    protected function aceptarFormal(User $cliente, SolicitudOrganizador|int $s, array $extra = []): TestResponse
    {
        $id = $s instanceof SolicitudOrganizador ? $s->id : $s;

        return $this->actingAs($cliente)->post("/api/solicitudes-organizador/{$id}/aceptar-cotizacion", array_merge([
            'acepta_terminos' => '1',
            'firma' => UploadedFile::fake()->image('firma.png', 300, 120),
            'identificacion' => UploadedFile::fake()->createWithContent('ine.pdf', str_pad("%PDF-1.4\n", 100 * 1024, ' ')),
        ], $extra), ['Accept' => 'application/json']);
    }

    /** Deja la identificación VERIFICADA (la revisión del admin que exige confirmar el pago). */
    protected function verificarIdentificacion(SolicitudOrganizador|int $s): void
    {
        $id = $s instanceof SolicitudOrganizador ? $s->id : $s;
        SolicitudDocumento::where('solicitud_id', $id)->where('tipo', 'identificacion_oficial')->update(['estatus' => 'verificado', 'verificado_at' => now()]);
    }
}
