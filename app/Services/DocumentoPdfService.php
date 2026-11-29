<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Prefactura;
use App\Models\Venta;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;

/** PDF de boletos y de pre-factura. Sin recursos remotos ni PHP incrustado: solo HTML propio escapado por Blade. */
class DocumentoPdfService
{
    public function boletos(Venta $venta): string
    {
        $venta->loadMissing(['evento.teatro', 'accesos']);
        $boletos = $venta->accesos->where('estatus', '!=', 'revocado')->values()->map(fn ($a) => [
            'acceso' => $a,
            'qr' => (new Builder(writer: new PngWriter, data: (string) $a->token_qr, size: 360, margin: 8))->build()->getDataUri(),
        ]);

        return $this->render('pdf.boletos', ['venta' => $venta, 'boletos' => $boletos]);
    }

    public function prefactura(Prefactura $prefactura): string
    {
        $prefactura->loadMissing(['venta.evento', 'venta.usuario']);

        return $this->render('pdf.prefactura', [
            'p' => $prefactura, 'venta' => $prefactura->venta, 'lineas' => $prefactura->venta->lineasResumen(),
            'integra' => hash_equals((string) $prefactura->hash, app(PrefacturaService::class)->huella($prefactura)),
        ]);
    }

    /** @param  array<string,mixed>  $datos */
    private function render(string $vista, array $datos): string
    {
        $opciones = new Options;
        $opciones->set('isRemoteEnabled', false);
        $opciones->set('isPhpEnabled', false);
        $opciones->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($opciones);
        $pdf->loadHtml(view($vista, $datos)->render());
        $pdf->setPaper('letter');
        $pdf->render();

        return (string) $pdf->output();
    }
}
