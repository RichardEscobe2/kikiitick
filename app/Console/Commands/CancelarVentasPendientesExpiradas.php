<?php

namespace App\Console\Commands;

use App\Mail\ConfirmacionCompraMail;
use App\Models\AsientoEvento;
use App\Models\Venta;
use App\Services\CompraService;
use App\Services\MercadoPagoService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Limpia las Ventas 'pendiente' abandonadas (checkout iniciado, pago nunca
 * completado) para que no se acumulen como registros huérfanos ni dejen asientos
 * bloqueados indefinidamente.
 *
 * La vigencia depende del método de pago:
 * - tarjeta: el bloqueo de asientos de RN-05 ya expiró a los 5 minutos, así que 15
 *   minutos de margen es tiempo de sobra para considerarlo abandonado.
 * - oxxo/efectivo: mientras la orden conserve butacas apartadas (su ficha sigue
 *   vigente) no se toca; se cancela cuando ese apartado venció.
 *
 * Antes de cancelar cualquier Venta, se re-verifica contra la API de Mercado Pago
 * (igual que kikiitick:reconciliar-pagos-pendientes) — la antigüedad por sí sola
 * nunca es prueba de abandono. Si el pago sí aparece aprobado, esta corrida la
 * confirma en vez de cancelarla, autocurando el mismo escenario documentado en
 * ReconciliarPagosPendientes (webhook con firma desactualizada, etc.).
 */
class CancelarVentasPendientesExpiradas extends Command
{
    protected $signature = 'kikiitick:cancelar-ventas-pendientes-expiradas';

    protected $description = 'Cancela las Ventas pendientes abandonadas (checkout sin completar) y libera sus asientos, verificando primero contra Mercado Pago que el pago realmente no se aprobó.';

    private const MINUTOS_MINIMOS = 15;

    public function __construct(
        private CompraService $compraService,
        private MercadoPagoService $mercadoPago,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $antiguas = fn (string $metodo) => Venta::where('metodo_pago', $metodo)
            ->where('estatus_pago', 'pendiente')
            ->where('fecha_venta', '<=', now()->subMinutes(self::MINUTOS_MINIMOS));

        $conApartadoVigente = AsientoEvento::where('estado', 'reservado')->where('reservado_hasta', '>=', now())
            ->whereNotNull('venta_id')->select('venta_id');

        $canceladas = $this->procesar($antiguas('tarjeta'))
            + $this->procesar($antiguas('oxxo')->whereNotIn('id', $conApartadoVigente));

        $this->info("Ventas pendientes canceladas: {$canceladas}.");

        return self::SUCCESS;
    }

    /** @param Builder<Venta> $consulta */
    private function procesar(Builder $consulta): int
    {
        $ventas = $consulta->get();

        $canceladas = 0;

        foreach ($ventas as $venta) {
            try {
                $pago = $this->mercadoPago->buscarPagoAprobado($venta);
            } catch (\Throwable $e) {
                Log::warning('Cancelación de pendientes: no se pudo verificar el pago antes de cancelar; se pospone al siguiente ciclo.', [
                    'venta_id' => $venta->id,
                    'exception' => $e,
                ]);

                continue;
            }

            if ($pago && ! $this->mercadoPago->coincideConVenta($pago, $venta)) {
                continue;   // pago aprobado por otro monto: ni se confirma ni se cancela; queda para revisión manual (ya auditado)
            }

            if ($pago) {
                // El pago sí se aprobó pero ni el webhook ni el retorno del usuario ni
                // la reconciliación programada lo confirmaron todavía — se confirma
                // aquí en vez de cancelar, y se envía el correo igual que en
                // ReconciliarPagosPendientes para no dejar al comprador sin sus boletos.
                if ($this->compraService->confirmarPagoAprobado($venta, (string) $pago->id)) {
                    $venta->refresh()->load(['usuario', 'accesos', 'evento.teatro']);

                    if ($venta->usuario?->correo) {
                        Mail::to($venta->usuario->correo)->queue(new ConfirmacionCompraMail($venta));
                    }
                }

                continue;
            }

            if ($this->compraService->cancelarVentaPendiente($venta)) {
                $canceladas++;
            }
        }

        return $canceladas;
    }
}
