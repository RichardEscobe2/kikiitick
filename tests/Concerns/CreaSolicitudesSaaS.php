<?php

namespace Tests\Concerns;

use App\Models\SolicitudOrganizador;
use App\Models\SolicitudRecinto;
use App\Models\User;

/** Solicitudes SaaS ya cotizadas, creadas directo en BD para probar las etapas posteriores sin repetir todo el flujo. */
trait CreaSolicitudesSaaS
{
    /**
     * @param  array<int,float|int|null>  $rentas  renta anual cotizada de cada recinto (null = sin cotizar por recinto)
     */
    protected function solicitudEnEsperaPago(User $cliente, array $rentas = [28000, 20000], float $comision = 12, string $estatus = 'en_espera_pago', string $tipo = 'alta_organizador'): SolicitudOrganizador
    {
        $total = array_sum(array_map(fn ($r) => (float) $r, $rentas));
        $s = SolicitudOrganizador::create([
            'usuario_id' => $cliente->id, 'tipo_solicitud' => $tipo, 'estatus' => $estatus,
            'razon_social' => 'Lucha Libre Neza S.A. de C.V.', 'rfc' => 'LLN210315AB7', 'telefono_contacto' => '5541928820',
            'monto_anual_cotizado' => $total, 'comision_por_boleto_cotizada' => $comision, 'comision_porcentaje' => min($comision, 12), 'meses_contrato' => 12,
            'datos_bancarios_pago' => 'BBVA CLABE 012180001234567890', 'cotizada_at' => now()->subDay(),
            'aceptada_cliente_at' => $estatus === 'en_espera_pago' ? now() : null,
            'cotizacion_vigente_hasta' => now()->addDays(15),
            'pago_confirmado_at' => $estatus === 'en_espera_pago' ? now() : null,
        ]);
        // Una solicitud ya aceptada lleva su evidencia de términos (RN-28); los documentos los añade quien lo necesite (`documentoDe`).
        if ($estatus === 'en_espera_pago') {
            $s->update(['terminos_version' => '2026-11', 'terminos_aceptados_at' => now(), 'aceptacion_ip' => '127.0.0.1', 'aceptacion_huella' => str_repeat('a', 64)]);
        }
        foreach ($rentas as $i => $renta) {
            SolicitudRecinto::create([
                'solicitud_id' => $s->id, 'nombre' => 'Recinto '.($i + 1), 'ubicacion' => 'CDMX', 'capacidad_declarada' => 12,
                'filas' => 3, 'columnas' => 4, 'tipo_escenario' => 'frontal', 'layout_json' => [],
                'renta_anual_cotizada' => $renta,
                // RN-30: pasada la revisión (cualquier estado posterior a pendiente_cotizacion) los recintos ya están dictaminados.
                'estatus_revision' => $estatus === 'pendiente_cotizacion' ? 'pendiente' : 'aprobado',
            ]);
        }

        return $s->fresh('recintos');
    }
}
