<?php

namespace App\Console\Commands;

use App\Mail\ConfirmacionCompraMail;
use App\Models\Venta;
use App\Services\CompraService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * RF-22 · Confirma como pagada una venta pendiente por la MISMA ruta que usan el webhook y el retorno del usuario
 * (`CompraService::confirmarPagoAprobado`). Solo fuera de producción y con `--confirm`. Cubre sobre todo OXXO,
 * un pago en tienda que no se puede disparar bajo demanda.
 */
class SimularPago extends Command
{
    protected $signature = 'kikiitick:simular-pago {venta : Id de la venta pendiente} {--confirm : Confirma que quieres marcarla como pagada}';

    protected $description = 'Simula la aprobación del pago de una venta pendiente (tarjeta u OXXO). Bloqueado en producción.';

    public function handle(CompraService $compra): int
    {
        if (app()->isProduction()) {
            $this->error('Este comando está bloqueado en producción.');

            return self::FAILURE;
        }

        $venta = Venta::find($this->argument('venta'));
        if (! $venta) {
            $this->error('No existe la venta #'.$this->argument('venta').'.');

            return self::FAILURE;
        }

        if ($venta->estatus_pago !== 'pendiente') {
            $this->error("La venta #{$venta->id} no está pendiente de pago (estatus: {$venta->estatus_pago}).");

            return self::FAILURE;
        }

        if (! $this->option('confirm')) {
            $this->warn("Se marcaría como PAGADA la venta #{$venta->id} ({$venta->metodo_pago}, \${$venta->monto_total}). Repite con --confirm para continuar.");

            return self::FAILURE;
        }

        if (! $compra->confirmarPagoAprobado($venta)) {
            $this->error("La venta #{$venta->id} no quedó confirmada (estatus: {$venta->fresh()->estatus_pago}).");

            return self::FAILURE;
        }

        $venta->refresh()->load(['usuario', 'accesos', 'evento.teatro']);
        if ($venta->usuario?->correo) {
            Mail::to($venta->usuario->correo)->queue(new ConfirmacionCompraMail($venta));
        }

        $this->info("Venta #{$venta->id} confirmada: {$venta->accesos->count()} boleto(s) emitido(s).");

        return self::SUCCESS;
    }
}
