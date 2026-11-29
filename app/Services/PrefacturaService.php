<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Prefactura;
use App\Models\Venta;
use Illuminate\Support\Carbon;

/**
 * Comprobante previo a la factura (NO es un CFDI). Copia los datos fiscales al crear la orden y, cuando el pago se
 * confirma, fija la hora UTC del servidor y un SHA-256 sobre `venta_id|rfc|monto|hora|folio`. La hora depende de la
 * sincronización NTP del host; el hash permite detectar alteraciones, no es un sello de un tercero certificado.
 */
class PrefacturaService
{
    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function registrarSolicitud(Venta $venta): ?Prefactura
    {
        $d = $venta->usuario?->datosFiscales;
        if (! $venta->requiere_factura || ! $d) {
            return null;
        }

        return Prefactura::firstOrCreate(['venta_id' => $venta->id], $d->only(['rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal', 'uso_cfdi', 'correo_facturacion']));
    }

    /** Idempotente: una pre-factura sellada nunca se vuelve a sellar. */
    public function sellar(Venta $venta): ?Prefactura
    {
        $venta = $venta->fresh();
        if (! $venta || ! $venta->requiere_factura || $venta->estatus_pago !== 'pagado') {
            return null;
        }

        $p = Prefactura::where('venta_id', $venta->id)->first() ?? $this->registrarSolicitud($venta);
        if (! $p || $p->hash) {
            return $p;
        }

        $hora = Carbon::now('UTC')->format('Y-m-d\TH:i:s.v\Z');
        $monto = number_format((float) $venta->monto_total, 2, '.', '');
        $p->fill(['folio' => $venta->folio, 'monto' => $monto, 'sellado_en' => $hora]);
        $p->hash = $this->huella($p);
        $p->save();

        $this->auditoria->registrar('AUDITORIA_VENTA_PREFACTURA', 'Pre-factura sellada', [
            'venta_id' => $venta->id, 'usuario_id' => $venta->usuario_id, 'folio' => $p->folio, 'sellado_en' => $hora, 'sha256' => $p->hash,
        ], 'INFO');

        return $p;
    }

    public function huella(Prefactura $p): string
    {
        return hash('sha256', implode('|', [$p->venta_id, $p->rfc, number_format((float) $p->monto, 2, '.', ''), $p->sellado_en, $p->folio]));
    }
}
