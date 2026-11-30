<?php

namespace Tests\Concerns;

use App\Models\Venta;
use App\Services\MercadoPagoService;
use MercadoPago\Resources\Payment;
use MercadoPago\Resources\Payment\PaymentSearchResult;
use MercadoPago\Resources\PaymentSearch;
use Mockery\MockInterface;

/** Mercado Pago de mentira: guarda los pagos, apunta los reembolsos y nunca sale a la red. */
trait SimulaMercadoPago
{
    /** @var array<int,Payment> pagos que «existen» en Mercado Pago */
    protected array $pagosMp = [];

    /** @var list<array{0:string,1:string}> reembolsos pedidos: [id de pago, clave de idempotencia] */
    protected array $reembolsosMp = [];

    protected bool $reembolsoFalla = false;

    protected function simularMercadoPago(): MockInterface
    {
        config([
            'services.mercadopago.reference_prefix' => 'prod-', 'services.mercadopago.reference_legacy_until' => null,
            'services.mercadopago.webhook_secret' => 'secreto-de-prueba',
        ]);

        return $this->partialMock(MercadoPagoService::class, function (MockInterface $m) {
            $m->shouldAllowMockingProtectedMethods();
            $m->shouldReceive('estaConfigurado')->andReturn(true);
            $m->shouldReceive('enviarPreferencia')->andReturn((object) ['id' => 'pref', 'init_point' => 'https://mp.test']);
            $m->shouldReceive('obtenerPago')->andReturnUsing(fn (int $id) => $this->pagosMp[$id] ?? throw new \RuntimeException('pago inexistente'));
            $m->shouldReceive('consultarPagos')->andReturnUsing(function (string $referencia) {
                $b = new PaymentSearch;
                $b->results = array_values(array_map(function (Payment $p) {
                    $r = new PaymentSearchResult;
                    foreach (['id', 'status', 'external_reference', 'transaction_amount', 'currency_id', 'date_created', 'date_approved'] as $campo) {
                        $r->{$campo} = $p->{$campo} ?? null;
                    }

                    return $r;
                }, array_filter($this->pagosMp, fn (Payment $p) => $p->external_reference === $referencia)));

                return $b;
            });
            $m->shouldReceive('reembolsar')->andReturnUsing(function (string $pagoId, string $clave) {
                if ($this->reembolsoFalla) {
                    throw new \RuntimeException('Mercado Pago no disponible');
                }
                $this->reembolsosMp[] = [$pagoId, $clave];

                return (object) ['id' => 9000 + count($this->reembolsosMp)];
            });
        });
    }

    protected function pagoMp(Venta $venta, int $id = 555, string $estado = 'approved', ?float $monto = null): Payment
    {
        $p = new Payment;
        $p->id = $id;
        $p->status = $estado;
        $p->external_reference = 'prod-'.$venta->id;
        $p->transaction_amount = $monto ?? (float) $venta->monto_total;
        $p->currency_id = 'MXN';
        $p->date_created = now()->format('Y-m-d\TH:i:s.vP');
        $p->date_approved = $p->date_created;

        return $this->pagosMp[$id] = $p;
    }

    /** Aviso firmado de Mercado Pago sobre un pago. */
    protected function avisarWebhook(int $pagoId)
    {
        $ts = time();
        $firma = "ts={$ts},v1=".hash_hmac('sha256', "id:{$pagoId};request-id:req-{$pagoId};ts:{$ts};", 'secreto-de-prueba');

        return $this->postJson("/api/pagos/webhook?data.id={$pagoId}", ['type' => 'payment', 'data' => ['id' => (string) $pagoId]], ['x-signature' => $firma, 'x-request-id' => "req-{$pagoId}"]);
    }
}
