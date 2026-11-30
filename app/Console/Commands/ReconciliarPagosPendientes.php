<?php

namespace App\Console\Commands;

use App\Mail\ConfirmacionCompraMail;
use App\Models\Venta;
use App\Services\CompraService;
use App\Services\MercadoPagoService;
use App\Services\ReembolsoService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Red de seguridad del flujo de pago en línea (Módulo 5): si tanto el webhook de
 * Mercado Pago como el retorno del usuario a ConfirmacionCompra.vue
 * (CompraController::reconciliarPagoPendiente) fallan en confirmar un pago
 * realmente aprobado, la Venta queda atorada en 'pendiente' para siempre — sin
 * boletos ni correo de confirmación. Ocurrió en producción el 2026-08-10:
 * MERCADOPAGO_WEBHOOK_SECRET quedó desactualizado tras rotar el túnel ngrok y ~3
 * semanas de notificaciones se rechazaron por SignatureMismatch; 3 órdenes con
 * pago aprobado nunca se confirmaron hasta reconciliarlas manualmente.
 *
 * Revisa periódicamente las Ventas 'tarjeta'/'oxxo' pendientes con más de
 * UMBRAL_MINUTOS de antigüedad (para no pisar el camino normal de confirmación
 * inmediata al volver del checkout) y las re-consulta contra la API de Mercado
 * Pago por external_reference.
 *
 * Además revisa, por tandas, las órdenes en línea canceladas hace poco (por si el pago llegó tarde: se recupera la
 * butaca o se reembolsa) y las pagadas (por si hubo devolución o contracargo y el aviso se perdió).
 *
 * Idempotente: reutiliza CompraService::confirmarPagoAprobado(), que ya usa
 * lockForUpdate y no confirma dos veces la misma Venta (RN-11).
 */
class ReconciliarPagosPendientes extends Command
{
    protected $signature = 'kikiitick:reconciliar-pagos-pendientes';

    protected $description = 'Re-consulta contra la API de Mercado Pago las órdenes pendientes cuyo pago pudo aprobarse sin que el webhook ni el retorno del usuario las confirmaran.';

    private const UMBRAL_MINUTOS = 10;

    /** Órdenes canceladas que aún se vigilan por un pago tardío, y cada cuánto. */
    private const DIAS_PAGO_TARDIO = 7;

    private const HORAS_ENTRE_REVISIONES_CANCELADAS = 1;

    /** Órdenes pagadas que aún admiten contracargo, cada cuánto se revisan y cuántas por corrida. */
    private const DIAS_CONTRACARGO = 180;

    private const HORAS_ENTRE_REVISIONES_PAGADAS = 6;

    private const TANDA = 50;

    public function __construct(
        private CompraService $compraService,
        private MercadoPagoService $mercadoPago,
        private ReembolsoService $reembolsos,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $ventas = Venta::whereIn('metodo_pago', ['tarjeta', 'oxxo'])
            ->where('estatus_pago', 'pendiente')
            ->where('fecha_venta', '<=', now()->subMinutes(self::UMBRAL_MINUTOS))
            ->get();

        $confirmadas = 0;

        foreach ($ventas as $venta) {
            try {
                $pago = $this->mercadoPago->buscarPagoAprobado($venta);
            } catch (\Throwable $e) {
                Log::warning('Reconciliación programada: no se pudo consultar el pago en Mercado Pago.', [
                    'venta_id' => $venta->id,
                    'exception' => $e,
                ]);

                continue;
            }

            if (! $pago || ! $this->mercadoPago->coincideConVenta($pago, $venta)) {
                continue;
            }

            if ($this->confirmar($venta, (string) $pago->id)) {
                $confirmadas++;
            }
        }

        $this->info("Reconciliación programada: {$confirmadas} orden(es) confirmada(s) de {$ventas->count()} revisada(s).");

        $tardias = $this->revisarCanceladas();
        $revertidas = $this->revisarPagadas();
        $this->info("Pagos tardíos atendidos: {$tardias}. Órdenes devueltas o con contracargo: {$revertidas}.");

        return self::SUCCESS;
    }

    private function confirmar(Venta $venta, string $pagoId): bool
    {
        if (! $this->compraService->confirmarPagoAprobado($venta, $pagoId)) {
            return false;
        }

        $venta->refresh()->load(['usuario', 'accesos', 'evento.teatro']);

        if ($venta->usuario?->correo) {
            Mail::to($venta->usuario->correo)->queue(new ConfirmacionCompraMail($venta));
        }

        return true;
    }

    /** @return Collection<int,Venta> la siguiente tanda en línea que toca revisar (las nunca revisadas primero) */
    private function tanda(string $estatus, int $dias, int $horas): Collection
    {
        return Venta::where('estatus_pago', $estatus)->whereNull('vendido_por_usuario_id')
            ->whereIn('metodo_pago', ['tarjeta', 'oxxo'])
            ->where('fecha_venta', '>=', now()->subDays($dias))
            ->where(fn ($q) => $q->whereNull('pago_revisado_at')->orWhere('pago_revisado_at', '<=', now()->subHours($horas)))
            ->orderByRaw('CASE WHEN pago_revisado_at IS NULL THEN 0 ELSE 1 END')->orderBy('pago_revisado_at')->orderBy('id')
            ->limit(self::TANDA)->get();
    }

    private function revisarCanceladas(): int
    {
        $atendidas = 0;
        foreach ($this->tanda('cancelado', self::DIAS_PAGO_TARDIO, self::HORAS_ENTRE_REVISIONES_CANCELADAS) as $venta) {
            try {
                $pago = $this->mercadoPago->buscarPagoAprobado($venta);
                if ($pago && $this->mercadoPago->coincideConVenta($pago, $venta)) {
                    $this->confirmar($venta, (string) $pago->id);
                    $atendidas++;
                }
                $venta->update(['pago_revisado_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning('Reconciliación programada: no se pudo revisar una orden cancelada.', ['venta_id' => $venta->id, 'exception' => $e]);
            }
        }

        return $atendidas;
    }

    private function revisarPagadas(): int
    {
        $revertidas = 0;
        foreach ($this->tanda('pagado', self::DIAS_CONTRACARGO, self::HORAS_ENTRE_REVISIONES_PAGADAS) as $venta) {
            try {
                $pagos = $venta->pago_id !== null ? [$this->mercadoPago->obtenerPago((int) $venta->pago_id)] : $this->mercadoPago->buscarPagos($venta);
                // Sin id guardado, si la orden conserva otro cobro aprobado, una devolución de un intento previo no la anula.
                $cobrada = $venta->pago_id === null && collect($pagos)->contains(fn ($p) => ($p->status ?? null) === 'approved' && $this->mercadoPago->montoCoincide($p, $venta));
                foreach ($cobrada ? [] : $pagos as $pago) {
                    if ($this->reembolsos->aplicarReversion($venta, $pago)) {
                        $revertidas++;
                        break;
                    }
                }
                $venta->update(['pago_revisado_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning('Reconciliación programada: no se pudo revisar una orden pagada.', ['venta_id' => $venta->id, 'exception' => $e]);
            }
        }

        return $revertidas;
    }
}
