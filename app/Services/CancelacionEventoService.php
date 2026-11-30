<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConfiguracionComercialException;
use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\AuditoriaEvento;
use App\Models\Evento;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\AvisoDePago;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Cancelación de un evento: se detiene la venta, se revocan los boletos, se piden los reembolsos y se avisa a cada
 * comprador. Es irreversible.
 */
class CancelacionEventoService
{
    public function __construct(
        private readonly CompraService $compra,
        private readonly ReembolsoService $reembolsos,
        private readonly AuditoriaService $auditoria,
    ) {}

    /**
     * @return array{ordenes_reembolso:int, reembolsos_mostrador:int, ordenes_pendientes_canceladas:int, boletos_revocados:int}
     *
     * @throws ConfiguracionComercialException 409 ya cancelado · 422 la función ya terminó
     */
    public function cancelar(Evento $evento, User $quien, string $motivo): array
    {
        return DB::transaction(function () use ($evento, $quien, $motivo) {
            $e = Evento::whereKey($evento->id)->lockForUpdate()->firstOrFail();
            if ($e->estatus === 'cancelado') {
                throw new ConfiguracionComercialException('Este evento ya está cancelado.', 409);
            }
            if ($e->yaTermino()) {
                throw new ConfiguracionComercialException('La función ya terminó: no se puede cancelar.', 422);
            }
            $e->update(['estatus' => 'cancelado', 'cancelado_at' => now(), 'motivo_cancelacion' => $motivo]);

            $resumen = ['ordenes_reembolso' => 0, 'reembolsos_mostrador' => 0, 'ordenes_pendientes_canceladas' => 0, 'boletos_revocados' => 0];
            $pagadas = collect();
            $pendientes = collect();
            foreach (Venta::where('evento_id', $e->id)->whereIn('estatus_pago', ['pagado', 'pendiente'])->orderBy('id')->lockForUpdate()->get() as $venta) {
                if ($venta->estatus_pago === 'pendiente') {
                    $this->compra->cancelarVentaPendiente($venta);
                    $resumen['ordenes_pendientes_canceladas']++;
                    $pendientes->push($venta);

                    continue;
                }
                $resumen['boletos_revocados'] += Acceso::where('venta_id', $venta->id)->where('estatus', '!=', 'revocado')->update(['estatus' => 'revocado']);
                $venta->update(['estatus_pago' => 'reembolso_pendiente']);
                $this->reembolsos->solicitar($venta, $venta->pago_id, Reembolso::EVENTO_CANCELADO, avisar: false);
                $resumen[$venta->vendido_por_usuario_id === null ? 'ordenes_reembolso' : 'reembolsos_mostrador']++;
                $pagadas->push($venta);
            }

            AsientoEvento::where('evento_id', $e->id)->where('estado', '!=', 'disponible')->update([
                'estado' => 'disponible', 'venta_id' => null, 'reservado_por_usuario_id' => null, 'reservado_hasta' => null,
                'lock_version' => DB::raw('lock_version + 1'),
            ]);

            $this->auditoria->registrar('AUDITORIA_EVENTO_CANCELADO', 'Evento cancelado', ['evento_id' => $e->id, 'motivo' => $motivo] + $resumen, 'WARN', $quien, 'evento', $e->id);
            $this->avisar($e, $motivo, $pagadas, $pendientes);
            if ($resumen['reembolsos_mostrador'] + $resumen['ordenes_reembolso'] > 0) {
                $this->reembolsos->alertarAdministradores('Evento cancelado con reembolsos', "«{$e->titulo}»: {$resumen['ordenes_reembolso']} orden(es) en línea por reembolsar y {$resumen['reembolsos_mostrador']} venta(s) de taquilla por devolver en mostrador.");
            }

            return $resumen;
        }, attempts: 3);
    }

    /**
     * Un aviso por comprador (no uno por orden).
     *
     * @param  Collection<int,Venta>  $pagadas
     * @param  Collection<int,Venta>  $pendientes
     */
    private function avisar(Evento $e, string $motivo, Collection $pagadas, Collection $pendientes): void
    {
        $inicio = "El evento «{$e->titulo}» se canceló. Motivo: {$motivo}.";

        [$mostrador, $enLinea] = $pagadas->concat($pendientes)->partition(fn (Venta $v) => $v->vendido_por_usuario_id !== null);
        foreach ($enLinea->groupBy('usuario_id') as $usuarioId => $ordenes) {
            $total = $ordenes->filter(fn (Venta $v) => $pagadas->contains('id', $v->id))->sum(fn (Venta $v) => (float) $v->monto_total);
            $detalle = $total > 0
                ? ' Tus boletos ya no permiten el ingreso y te devolveremos $'.number_format($total, 2).' MXN por el mismo medio de pago.'
                : ' Tu orden pendiente se canceló: no la pagues. Si ya la pagaste, te devolveremos el dinero.';
            User::find($usuarioId)?->notify(new AvisoDePago('evento_cancelado', 'Evento cancelado', $inicio.$detalle, '/mis-boletos'));
        }

        $correos = $this->correosDeMostrador($mostrador);
        foreach ($mostrador->groupBy(fn (Venta $v) => mb_strtolower((string) ($correos[$v->id] ?? ''))) as $correo => $ordenes) {
            if ($correo === '') {
                continue;
            }
            $folios = $ordenes->pluck('folio')->implode(', ');
            Notification::route('mail', $correo)->notify(new AvisoDePago('evento_cancelado', 'Evento cancelado', "{$inicio} Tus boletos ({$folios}) ya no permiten el ingreso; solicita la devolución en la taquilla donde compraste.", '/'));
        }
    }

    /**
     * Correo de cada venta de mostrador; las anteriores a guardarlo en la venta lo tienen en la auditoría.
     *
     * @param  Collection<int,Venta>  $ventas
     * @return array<int,string>
     */
    private function correosDeMostrador(Collection $ventas): array
    {
        $correos = $ventas->filter->correo_comprador->mapWithKeys(fn (Venta $v) => [$v->id => $v->correo_comprador])->all();
        $faltan = $ventas->pluck('id')->diff(array_keys($correos))->flip();
        if ($faltan->isNotEmpty()) {
            AuditoriaEvento::where('categoria', 'venta_pos')->orderBy('id')->chunk(500, function ($filas) use (&$correos, $faltan) {
                foreach ($filas as $f) {
                    $id = (int) ($f->contexto['venta_id'] ?? 0);
                    if ($faltan->has($id) && ! empty($f->contexto['cliente_email'])) {
                        $correos[$id] = $f->contexto['cliente_email'];
                    }
                }
            });
        }

        return $correos;
    }
}
