<?php

namespace Tests\Unit;

use App\Models\Venta;
use App\Services\MercadoPagoService;
use MercadoPago\Resources\Payment\PaymentSearchResult;
use MercadoPago\Resources\PaymentSearch;
use Tests\TestCase;

/** PaymentClient::search() devuelve PaymentSearch->results = PaymentSearchResult[], no Payment (TypeError en la reconciliación). */
class MercadoPagoBusquedaPagosTest extends TestCase
{
    private function venta(int $id): Venta
    {
        $v = new Venta;
        $v->id = $id;
        $v->monto_total = 100;
        $v->created_at = now()->subHour();

        return $v;
    }

    private function resultado(int $id, string $status, string $ref): PaymentSearchResult
    {
        $r = new PaymentSearchResult;
        $r->id = $id;
        $r->status = $status;
        $r->external_reference = (new MercadoPagoService)->referencia($this->venta((int) $ref));
        $r->transaction_amount = 100.0;
        $r->currency_id = 'MXN';
        $r->date_created = now()->format('Y-m-d\TH:i:s.vP');

        return $r;
    }

    private function busqueda(?array $results): PaymentSearch
    {
        $b = new PaymentSearch;
        if ($results !== null) {
            $b->results = $results;
        }

        return $b;
    }

    public function test_devuelve_el_primer_pago_aprobado_de_la_venta(): void
    {
        $b = $this->busqueda([
            $this->resultado(1, 'rejected', '7'),
            $this->resultado(2, 'approved', '99'),   // otra referencia: se ignora
            $this->resultado(3, 'approved', '7'),
        ]);

        $pago = (new MercadoPagoService)->primerPagoAprobado($b, $this->venta(7));

        $this->assertInstanceOf(PaymentSearchResult::class, $pago);
        $this->assertSame(3, $pago->id);
    }

    public function test_sin_aprobados_resultados_vacios_o_inexistentes_devuelve_null(): void
    {
        $svc = new MercadoPagoService;

        $this->assertNull($svc->primerPagoAprobado($this->busqueda([$this->resultado(1, 'pending', '7')]), $this->venta(7)));
        $this->assertNull($svc->primerPagoAprobado($this->busqueda([]), $this->venta(7)));
        $this->assertNull($svc->primerPagoAprobado($this->busqueda(null), $this->venta(7)));
    }
}
