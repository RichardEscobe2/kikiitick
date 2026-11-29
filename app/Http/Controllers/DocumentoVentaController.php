<?php

namespace App\Http\Controllers;

use App\Models\Prefactura;
use App\Models\Venta;
use App\Services\DocumentoPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Descargas del comprador (o del admin como soporte): una venta ajena se comporta como inexistente. */
class DocumentoVentaController extends Controller
{
    public function __construct(private readonly DocumentoPdfService $pdf) {}

    public function boletos(Request $request, int $id): Response
    {
        $venta = $this->pagadaYVisible($request, $id);
        abort_unless($venta->accesos()->where('estatus', '!=', 'revocado')->exists(), 404, 'Esta orden no tiene boletos vigentes.');

        return $this->descarga($this->pdf->boletos($venta), "boletos-{$venta->folio}.pdf");
    }

    public function prefactura(Request $request, int $id): Response
    {
        $venta = $this->pagadaYVisible($request, $id);
        $p = Prefactura::where('venta_id', $venta->id)->whereNotNull('hash')->first();
        abort_unless($p !== null, 404, 'Esta orden no tiene pre-factura.');

        return $this->descarga($this->pdf->prefactura($p), "prefactura-{$venta->folio}.pdf");
    }

    private function pagadaYVisible(Request $request, int $id): Venta
    {
        $venta = Venta::find($id);
        $usuario = $request->user();
        abort_unless($venta && ($venta->usuario_id === $usuario->id || $usuario->esAdmin()) && $venta->estatus_pago === 'pagado', 404, 'Orden no encontrada.');

        return $venta;
    }

    private function descarga(string $contenido, string $nombre): Response
    {
        return response($contenido, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$nombre}\"", 'Cache-Control' => 'private, no-store']);
    }
}
