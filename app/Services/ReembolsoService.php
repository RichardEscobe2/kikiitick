<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\ProcesarReembolso;
use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\AvisoDePago;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Dinero que sale: reembolsos que decide KikiiTick y devoluciones o contracargos que informa Mercado Pago.
 * Todo es idempotente: repetir un aviso o reintentar un envío nunca devuelve dos veces el mismo cobro.
 */
class ReembolsoService
{
    /** Intentos fallidos tras los que un reembolso deja de reintentarse y queda para revisión manual. */
    public const MAX_INTENTOS = 10;

    /** Estados de Mercado Pago en los que el dinero ya no está cobrado. */
    public const ESTADOS_REVERTIDOS = ['refunded', 'charged_back', 'cancelled'];

    private const MOTIVOS = [
        Reembolso::PAGO_TARDIO => 'tu pago llegó cuando la orden ya había vencido',
        Reembolso::BUTACAS_NO_DISPONIBLES => 'tus butacas ya no estaban disponibles cuando se aprobó el pago',
        Reembolso::EVENTO_CANCELADO => 'el evento se canceló',
        Reembolso::PAGO_DUPLICADO => 'se cobró dos veces la misma orden',
    ];

    public function __construct(private readonly AuditoriaService $auditoria, private readonly MercadoPagoService $mercadoPago) {}

    /**
     * Registra que hay que devolver un cobro. Las ventas de taquilla se devuelven en el mostrador (quedan `manual`); las
     * de en línea se envían a Mercado Pago en cola.
     *
     * @param  bool  $avisar  false cuando quien llama ya notifica al comprador (cancelación de evento)
     */
    public function solicitar(Venta $venta, ?string $pagoId, string $motivo, bool $avisar = true, ?float $monto = null): Reembolso
    {
        $existente = $pagoId !== null
            ? Reembolso::where('payment_id', $pagoId)->first()
            : Reembolso::where('venta_id', $venta->id)->whereNull('payment_id')->where('motivo', $motivo)->first();
        if ($existente) {
            return $existente;
        }

        $taquilla = $venta->vendido_por_usuario_id !== null;
        $r = Reembolso::create([
            'venta_id' => $venta->id,
            'payment_id' => $pagoId,
            'monto' => $monto ?? $venta->monto_total,
            'motivo' => $motivo,
            'metodo' => $taquilla ? 'taquilla' : 'mercado_pago',
            'estado' => $taquilla ? 'manual' : 'pendiente',
        ]);

        $this->auditoria->registrar('AUDITORIA_PAGO_REEMBOLSO', 'Reembolso requerido: '.self::MOTIVOS[$motivo], [
            'venta_id' => $venta->id, 'reembolso_id' => $r->id, 'payment_id' => $pagoId, 'monto' => (float) $r->monto, 'metodo' => $r->metodo,
        ], 'WARN', null, 'venta', $venta->id);

        $monto = '$'.number_format((float) $r->monto, 2).' MXN';
        if ($motivo !== Reembolso::EVENTO_CANCELADO) {
            $this->alertarAdministradores('Reembolso requerido', "Orden {$venta->folio}: se devolverán {$monto} porque ".self::MOTIVOS[$motivo].'.');
        }
        if ($avisar && ! $taquilla) {
            $this->avisarComprador($venta, 'reembolso', 'Te reembolsaremos tu pago', "Orden {$venta->folio}: vamos a devolverte {$monto} porque ".self::MOTIVOS[$motivo].'. El abono puede tardar según tu banco o medio de pago.');
        }

        if ($r->estado === 'pendiente') {
            ProcesarReembolso::dispatch($r->id)->afterCommit();
        }

        return $r;
    }

    /** Envía a Mercado Pago un reembolso pendiente. */
    public function procesar(Reembolso $r): void
    {
        if (! $this->mercadoPago->estaConfigurado()) {
            return;
        }
        // Reclamo atómico: la cola y la tarea programada no pueden enviarlo a la vez.
        $ganado = Reembolso::whereKey($r->id)->where('estado', 'pendiente')
            ->where(fn ($q) => $q->whereNull('bloqueado_hasta')->orWhere('bloqueado_hasta', '<', now()))
            ->update(['bloqueado_hasta' => now()->addMinutes(5), 'intentos' => DB::raw('intentos + 1')]);
        if (! $ganado) {
            return;
        }
        $r->refresh();
        $venta = Venta::findOrFail($r->venta_id);

        try {
            $pagoId = $r->payment_id;
            if ($pagoId === null) {
                // Órdenes anteriores a que se guardara el id del pago: se localiza por su referencia.
                $pagos = $this->mercadoPago->buscarPagos($venta);
                $exacto = collect($pagos)->first(fn ($p) => in_array($p->status ?? null, ['approved', 'refunded', 'charged_back'], true) && $this->mercadoPago->montoCoincide($p, $venta));
                if (! $exacto) {
                    $this->dejarManual($r, $venta, 'No hay un pago aprobado en Mercado Pago para esta orden.');

                    return;
                }
                $pagoId = (string) $exacto->id;
                $r->update(['payment_id' => $pagoId]);
                if (($exacto->status ?? null) !== 'approved') {
                    $this->completar($r);

                    return;
                }
            }

            // La clave lleva el pago: una base restaurada repite ids y Mercado Pago devolvería la respuesta de otro reembolso.
            $respuesta = $this->mercadoPago->reembolsar($pagoId, "kt-reembolso-{$r->id}-{$pagoId}");
            $r->update(['referencia_externa' => (string) ($respuesta->id ?? '')]);
            $this->completar($r);
        } catch (\Throwable $e) {
            // Puede que ya esté devuelto (reintento tras una respuesta perdida): manda el estado real del pago.
            if ($r->payment_id !== null && $this->yaRevertido($r->payment_id)) {
                $this->completar($r);

                return;
            }
            Log::error('No se pudo reembolsar el pago en Mercado Pago.', ['reembolso_id' => $r->id, 'venta_id' => $venta->id, 'exception' => $e]);
            $error = mb_substr(class_basename($e).': '.$e->getMessage(), 0, 255);
            if ($r->intentos >= self::MAX_INTENTOS) {
                $this->dejarManual($r, $venta, $error);

                return;
            }
            $r->update(['ultimo_error' => $error, 'bloqueado_hasta' => null]);
        }
    }

    /** Cierra un reembolso que se devolvió a mano (mostrador o panel de Mercado Pago). */
    public function marcarDevuelto(Reembolso $r): bool
    {
        if ($r->estado === 'completado') {
            return false;
        }
        $this->completar($r);

        return true;
    }

    /**
     * Mercado Pago informa que un cobro se devolvió, se contracargó o se anuló: se invalidan los boletos y la orden deja
     * de contar como ingreso. Solo actúa sobre el pago que pagó la orden (o sobre un reembolso ya registrado).
     *
     * @return bool true si esta llamada cambió la orden
     */
    public function aplicarReversion(Venta $venta, object $pago): bool
    {
        $estadoMp = (string) ($pago->status ?? '');
        $pagoId = (string) ($pago->id ?? '');
        if (! in_array($estadoMp, self::ESTADOS_REVERTIDOS, true) || $pagoId === '' || ! $this->mercadoPago->esPagoDeLaOrden($pago, $venta)) {
            return false;
        }

        return DB::transaction(function () use ($venta, $pago, $pagoId, $estadoMp) {
            $v = Venta::whereKey($venta->id)->lockForUpdate()->firstOrFail();
            $registrado = Reembolso::where('payment_id', $pagoId)->first();
            if ($registrado && $registrado->estado !== 'completado') {
                $registrado->update(['estado' => 'completado', 'completado_at' => now(), 'bloqueado_hasta' => null]);
            }

            // ¿Es el cobro de la orden? Con id guardado, ese; sin él, el del monto exacto.
            $principal = $v->pago_id !== null ? $v->pago_id === $pagoId : $this->mercadoPago->montoCoincide($pago, $v);
            if (! $principal || $registrado?->motivo === Reembolso::PAGO_DUPLICADO || $v->vendido_por_usuario_id !== null) {
                return false;
            }

            $nuevo = $estadoMp === 'charged_back' ? 'contracargo' : 'reembolsado';
            if ($v->estatus_pago === $nuevo || $v->estatus_pago === 'contracargo') {
                return false;
            }
            // Un pago anulado que nunca se aprobó no cambia una orden sin cobrar: puede pagarse con otro intento.
            if ($estadoMp === 'cancelled' && in_array($v->estatus_pago, ['pendiente', 'cancelado', 'fallido'], true)) {
                return false;
            }

            $anterior = $v->estatus_pago;
            $usados = Acceso::where('venta_id', $v->id)->where('estatus', 'validado')->count();
            Acceso::where('venta_id', $v->id)->update(['estatus' => 'revocado']);
            $this->devolverAlInventario($v, $usados > 0);
            $v->update(['estatus_pago' => $nuevo, 'pago_id' => $pagoId]);
            Reembolso::where('venta_id', $v->id)->where('motivo', '!=', Reembolso::PAGO_DUPLICADO)->where('estado', '!=', 'completado')
                ->update(['estado' => 'completado', 'completado_at' => now(), 'bloqueado_hasta' => null]);

            $contracargo = $nuevo === 'contracargo';
            $this->auditoria->registrar($contracargo ? 'AUDITORIA_PAGO_CONTRACARGO' : 'AUDITORIA_PAGO_DEVUELTO', $contracargo ? 'Contracargo: boletos revocados' : 'Pago devuelto: boletos revocados', [
                'venta_id' => $v->id, 'payment_id' => $pagoId, 'monto' => (float) $v->monto_total, 'estado_mercado_pago' => $estadoMp,
                'estado_anterior' => $anterior, 'boletos_ya_usados' => $usados,
            ], $contracargo ? 'CRIT' : 'WARN', null, 'venta', $v->id);

            // Si KikiiTick ya había avisado de este reembolso no se repite el aviso.
            if ($anterior !== 'reembolso_pendiente' || $contracargo) {
                $detalle = $usados > 0 ? " Atención: {$usados} boleto(s) ya habían entrado." : '';
                $this->alertarAdministradores($contracargo ? 'Contracargo recibido' : 'Pago devuelto', "Orden {$v->folio} por $".number_format((float) $v->monto_total, 2).' MXN: los boletos quedaron revocados.'.$detalle);
                $this->avisarComprador($v, 'boletos_revocados', 'Tus boletos quedaron sin efecto', "Orden {$v->folio}: Mercado Pago informó ".($contracargo ? 'un contracargo' : 'la devolución del pago').', por lo que los boletos de esta orden ya no permiten el ingreso.');
            }

            return true;
        }, attempts: 3);
    }

    public function alertarAdministradores(string $titulo, string $mensaje): void
    {
        Notification::send(User::where('rol', 'admin')->get(), new AvisoDePago('alerta_pago', $titulo, $mensaje, '/'));
    }

    private function avisarComprador(Venta $venta, string $tipo, string $titulo, string $mensaje): void
    {
        $venta->usuario?->notify(new AvisoDePago($tipo, $titulo, $mensaje, '/confirmacion/'.$venta->id));
    }

    /** Las butacas de una orden devuelta vuelven a la venta, salvo que alguien ya haya entrado o la función haya empezado. */
    private function devolverAlInventario(Venta $venta, bool $conIngresos): void
    {
        $evento = Evento::withTrashed()->find($venta->evento_id);
        $revendible = ! $conIngresos && $evento && ! $evento->yaComenzo();
        $q = AsientoEvento::where('venta_id', $venta->id);
        if (! $revendible) {
            $q->where('estado', 'reservado');
        }
        $q->update([
            'estado' => 'disponible', 'venta_id' => null, 'reservado_por_usuario_id' => null, 'reservado_hasta' => null,
            'lock_version' => DB::raw('lock_version + 1'),
        ]);
    }

    private function completar(Reembolso $r): void
    {
        DB::transaction(function () use ($r) {
            $venta = Venta::whereKey($r->venta_id)->lockForUpdate()->firstOrFail();
            $r->update(['estado' => 'completado', 'completado_at' => now(), 'bloqueado_hasta' => null, 'ultimo_error' => null]);
            if ($r->motivo !== Reembolso::PAGO_DUPLICADO && $venta->estatus_pago === 'reembolso_pendiente') {
                $venta->update(['estatus_pago' => 'reembolsado']);
            }
            $this->auditoria->registrar('AUDITORIA_PAGO_REEMBOLSADO', 'Reembolso completado', [
                'venta_id' => $r->venta_id, 'reembolso_id' => $r->id, 'payment_id' => $r->payment_id, 'monto' => (float) $r->monto, 'metodo' => $r->metodo,
            ], 'INFO', null, 'venta', $r->venta_id);
        }, attempts: 3);
    }

    private function dejarManual(Reembolso $r, Venta $venta, string $motivo): void
    {
        $r->update(['estado' => 'manual', 'ultimo_error' => mb_substr($motivo, 0, 255), 'bloqueado_hasta' => null]);
        $this->auditoria->registrar('AUDITORIA_PAGO_REEMBOLSO_MANUAL', 'Un reembolso requiere revisión manual', [
            'venta_id' => $venta->id, 'reembolso_id' => $r->id, 'motivo' => $motivo,
        ], 'CRIT', null, 'venta', $venta->id);
        $this->alertarAdministradores('Reembolso pendiente de revisión manual', "Orden {$venta->folio} por $".number_format((float) $r->monto, 2)." MXN (reembolso #{$r->id}): {$motivo}");
    }

    private function yaRevertido(string $pagoId): bool
    {
        try {
            return in_array($this->mercadoPago->obtenerPago((int) $pagoId)->status ?? null, ['refunded', 'charged_back'], true);
        } catch (\Throwable) {
            return false;
        }
    }
}
