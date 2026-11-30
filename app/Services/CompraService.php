<?php

namespace App\Services;

use App\Exceptions\CompraException;
use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\DetalleVenta;
use App\Models\Evento;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Compra online y de taquilla sobre el modelo por evento.
 *
 * Concurrencia — bloqueo OPTIMISTA, sin lockForUpdate sobre filas que podrían no existir:
 * cada transición de una butaca es un único UPDATE condicional al estado esperado
 * (…WHERE estado = 'disponible' OR hold vencido…) que incrementa lock_version. Se comparan las
 * filas afectadas con las pedidas: si no coinciden, otro comprador ganó alguna butaca y toda la
 * transacción se revierte (todo o nada). Es atómico por fila en MySQL y SQLite, no genera gap
 * locks y las colisiones se resuelven como un 422 limpio en vez de un deadlock.
 *
 * Históricos — cada línea de venta (una por butaca) congela nombre de zona, precio unitario y
 * comisión: editar después la zona o su tarifa jamás altera ventas, reportes ni boletos ya emitidos.
 */
class CompraService
{
    /** Duración estricta del bloqueo temporal de asientos (RN-05): 5 minutos / 300 segundos. */
    public const MINUTOS_RESERVA = 5;

    /** Tope duro por orden en línea (RN-08); cada evento puede fijar uno menor en `max_boletos_por_orden`. */
    public const MAX_BOLETOS_POR_ORDEN = 7;

    // ───────────────────────── Reserva temporal ─────────────────────────

    /**
     * Bloquea temporalmente las butacas para el usuario (todo o nada).
     *
     * @param  array<int,int|string>  $asientoIds
     *
     * @throws CompraException
     */
    /**
     * Reserva en curso de un usuario (RF-21): los asientos que tiene apartados, sin orden ligada y con el plazo
     * vigente. El servidor es la fuente de verdad; el cliente solo la refleja. Una sola reserva viva por usuario
     * (`reservarAsientos` reemplaza la propia anterior); si hubiera datos de más de un evento se toma el más reciente.
     *
     * @return array{evento: Evento, asientos: list<array<string,mixed>>, expira_en: Carbon, segundos_restantes: int, sin_efectivo: array{codigo:string, mensaje:string}|null}|null
     */
    public function reservaVigenteDe(User $usuario): ?array
    {
        $ahora = Carbon::now();
        $filas = AsientoEvento::query()
            ->join('asientos', 'asientos.id', '=', 'asientos_evento.asiento_id')
            ->leftJoin('zonas_evento as ze', 'ze.id', '=', 'asientos_evento.zona_evento_id')
            ->where('asientos_evento.estado', 'reservado')
            ->whereNull('asientos_evento.venta_id')
            ->where('asientos_evento.reservado_por_usuario_id', $usuario->id)
            ->where('asientos_evento.reservado_hasta', '>', $ahora)
            ->orderByDesc('asientos_evento.reservado_hasta')
            ->get([
                'asientos_evento.evento_id', 'asientos_evento.reservado_hasta', 'asientos.id as asiento_id', 'asientos.fila', 'asientos.numero', 'asientos.codigo',
                'ze.nombre as zona_nombre', 'ze.precio_base', 'ze.comision_unitaria as comision_zona',
            ]);

        if ($filas->isEmpty()) {
            return null;
        }

        $eventoId = $filas->first()->evento_id;
        $filas = $filas->where('evento_id', $eventoId)->values();
        $evento = Evento::find($eventoId);
        if (! $evento) {
            return null;
        }

        // Se informa el plazo más cercano: es el que de verdad corre contra el comprador.
        $expiraEn = Carbon::parse($filas->min('reservado_hasta'));

        return [
            'evento' => $evento,
            'asientos' => $filas->map(fn ($f) => [
                'id' => (int) $f->asiento_id,
                'etiqueta' => $f->codigo ?: $f->fila.$f->numero,
                'nombre_zona' => $f->zona_nombre,
                'precio_base' => (float) $f->precio_base,
                'comision' => $evento->comisionPorBoleto((float) $f->precio_base, (float) $f->comision_zona),
            ])->all(),
            'expira_en' => $expiraEn,
            'segundos_restantes' => max(0, (int) $ahora->diffInSeconds($expiraEn, false)),
            'sin_efectivo' => $this->motivoSinEfectivo($usuario, $evento),
        ];
    }

    public function reservarAsientos(User $usuario, int $eventoId, array $asientoIds): array
    {
        $asientoIds = $this->normalizarIds($asientoIds);
        $noDisponible = 'Este evento no está disponible para reservas en este momento.';
        $this->exigirLimiteDeOrden($this->eventoEnVentaOFalla($eventoId, $noDisponible), count($asientoIds));

        $expiraEn = DB::transaction(function () use ($usuario, $eventoId, $asientoIds, $noDisponible) {
            $this->bloquearComprador($usuario);
            $evento = $this->eventoEnVentaOFalla($eventoId, $noDisponible, bloquear: true);
            $this->liberarReservasExpiradas($eventoId);
            $this->cargarLineas($eventoId, $asientoIds); // valida: existen, tienen zona y tarifa > 0

            // Una sola reserva viva por persona: lo apartado antes (sin orden) que ya no se pide se suelta.
            $this->soltarApartadosPropios($usuario, $eventoId, $asientoIds);
            $this->exigirTopePorPersona($usuario, $evento, $asientoIds);

            $ahora = Carbon::now();
            [$expiraEn, $consecutivos] = $this->plazoDeApartado($usuario, $eventoId, $asientoIds, $ahora);

            // UPDATE atómico: solo gana butacas libres, con hold vencido, o con hold PROPIO sin orden ligada.
            $ganadas = 0;
            foreach ($asientoIds as $asientoId) {
                $ganadas += AsientoEvento::where('evento_id', $eventoId)
                    ->where('asiento_id', $asientoId)
                    ->where(function ($q) use ($usuario, $ahora) {
                        $q->where('estado', 'disponible')
                            ->orWhere(fn ($s) => $s->where('estado', 'reservado')->where('reservado_hasta', '<', $ahora))
                            ->orWhere(fn ($s) => $s->where('estado', 'reservado')
                                ->where('reservado_por_usuario_id', $usuario->id)->whereNull('venta_id'));
                    })
                    ->update([
                        'estado' => 'reservado',
                        'reservado_por_usuario_id' => $usuario->id,
                        'reservado_hasta' => $expiraEn,
                        'venta_id' => null,
                        'hold_usuario_id' => $usuario->id,
                        'hold_hasta' => $expiraEn,
                        'hold_consecutivos' => $consecutivos[$asientoId] ?? 1,
                        'lock_version' => DB::raw('lock_version + 1'),
                    ]);
            }

            if ($ganadas !== count($asientoIds)) {
                throw new CompraException('Uno o más asientos seleccionados ya fueron apartados o vendidos. Por favor selecciona otros.');
            }

            return $expiraEn;
        }, attempts: 3);

        app(AuditoriaService::class)->registrar('AUDITORIA_RESERVA', 'Asientos bloqueados temporalmente', [
            'usuario_id' => $usuario->id,
            'evento_id' => $eventoId,
            'asiento_ids' => $asientoIds,
            'expira_en' => $expiraEn->toIso8601String(),
        ], 'INFO');

        $segundos = max(0, (int) ceil(Carbon::now()->diffInSeconds($expiraEn, false)));
        $completo = $segundos >= self::MINUTOS_RESERVA * 60 - 5;

        return [
            'message' => $completo
                ? 'Asientos reservados temporalmente por '.self::MINUTOS_RESERVA.' minutos.'
                : 'Ya tenías butacas apartadas: se conserva el tiempo que te quedaba (el apartado no se renueva).',
            'expira_en' => $expiraEn->toIso8601String(),
            'tiempo_limite_seg' => $completo ? self::MINUTOS_RESERVA * 60 : $segundos,
        ];
    }

    /**
     * Serializa las operaciones de una misma persona: sin esto, dos peticiones simultáneas pasarían el tope a la vez.
     * La fila siempre existe (no hay bloqueos de hueco) y es la primera lectura de la transacción.
     */
    private function bloquearComprador(User $usuario): void
    {
        User::withTrashed()->whereKey($usuario->id)->lockForUpdate()->value('id');
    }

    /** @param array<int,int> $conservar butacas del evento que siguen en la petición */
    private function soltarApartadosPropios(User $usuario, int $eventoId, array $conservar): void
    {
        AsientoEvento::where('reservado_por_usuario_id', $usuario->id)
            ->where('estado', 'reservado')
            ->whereNull('venta_id')
            ->where(fn ($q) => $q->where('evento_id', '!=', $eventoId)->orWhereNotIn('asiento_id', $conservar))
            ->update([
                'estado' => 'disponible',
                'reservado_por_usuario_id' => null,
                'reservado_hasta' => null,
                'lock_version' => DB::raw('lock_version + 1'),
            ]);
    }

    /**
     * Tope POR PERSONA y evento (no por petición): lo comprado en línea y vigente, más lo apartado, más lo que se pide.
     *
     * @param  array<int,int>  $pedidas
     */
    private function exigirTopePorPersona(User $usuario, Evento $evento, array $pedidas): void
    {
        $comprados = DB::table('accesos')->join('ventas', 'ventas.id', '=', 'accesos.venta_id')
            ->where('ventas.usuario_id', $usuario->id)->where('ventas.evento_id', $evento->id)
            ->whereNull('ventas.vendido_por_usuario_id')->where('ventas.estatus_pago', 'pagado')
            ->where('accesos.estatus', '!=', 'revocado')->count();
        $apartados = AsientoEvento::where('evento_id', $evento->id)->where('estado', 'reservado')
            ->where('reservado_por_usuario_id', $usuario->id)->where('reservado_hasta', '>=', Carbon::now())
            ->whereNotIn('asiento_id', $pedidas)->count();

        $max = $this->maximoDeBoletos($evento);
        if ($comprados + $apartados + count($pedidas) > $max) {
            throw new CompraException("Este evento permite máximo {$max} boleto(s) por persona. Ya tienes {$comprados} comprado(s) y {$apartados} apartado(s) en una orden pendiente.");
        }
    }

    /**
     * Plazo del apartado sin renovaciones: repetir butacas conserva el plazo que ya corría (aunque se hayan soltado un
     * momento) y, tras el máximo de apartados seguidos sin comprar, esa butaca descansa para esa persona.
     *
     * @param  array<int,int>  $asientoIds
     * @return array{0:Carbon,1:array<int,int>} [vence, apartados consecutivos por butaca]
     */
    private function plazoDeApartado(User $usuario, int $eventoId, array $asientoIds, Carbon $ahora): array
    {
        $enfriamiento = (int) config('kikitick.enfriamiento_apartado_minutos');
        $expiraEn = $ahora->copy()->addMinutes(self::MINUTOS_RESERVA);
        $consecutivos = [];

        $previas = AsientoEvento::where('evento_id', $eventoId)->whereIn('asiento_id', $asientoIds)
            ->where('hold_usuario_id', $usuario->id)->whereNotNull('hold_hasta')->get();

        foreach ($previas as $b) {
            if ($b->hold_hasta->gt($ahora)) {
                $consecutivos[(int) $b->asiento_id] = (int) $b->hold_consecutivos;
                $expiraEn = $expiraEn->min($b->hold_hasta);

                continue;
            }
            if ($b->hold_hasta->copy()->addMinutes($enfriamiento)->lte($ahora)) {
                continue;   // ya descansó: cuenta de nuevo desde uno
            }
            if ((int) $b->hold_consecutivos >= (int) config('kikitick.apartados_por_butaca')) {
                $minutos = max(1, (int) ceil($ahora->diffInSeconds($b->hold_hasta->copy()->addMinutes($enfriamiento), false) / 60));
                throw new CompraException("Ya apartaste alguna de estas butacas varias veces sin completar la compra. Podrás volver a apartarla en {$minutos} minuto(s), o elige otras.");
            }
            $consecutivos[(int) $b->asiento_id] = (int) $b->hold_consecutivos + 1;
        }

        return [Carbon::instance($expiraEn), $consecutivos];
    }

    /**
     * Libera las reservas ('reservado') del evento cuyo reservado_hasta ya pasó. $ahora se fija UNA
     * vez para que el conteo y el UPDATE vean el mismo corte de tiempo. Conserva venta_id: un pago
     * tardío puede recuperar la butaca si nadie la tomó mientras tanto (ver confirmarPagoAprobado).
     */
    private function liberarReservasExpiradas(int $eventoId): void
    {
        $ahora = Carbon::now();

        $idsLiberados = AsientoEvento::where('evento_id', $eventoId)
            ->where('estado', 'reservado')
            ->where('reservado_hasta', '<', $ahora)
            ->pluck('asiento_id');

        if ($idsLiberados->isEmpty()) {
            return;
        }

        AsientoEvento::where('evento_id', $eventoId)
            ->where('estado', 'reservado')
            ->where('reservado_hasta', '<', $ahora)
            ->update([
                'estado' => 'disponible',
                'reservado_por_usuario_id' => null,
                'reservado_hasta' => null,
                'lock_version' => DB::raw('lock_version + 1'),
                // Contador de reservas que vencieron sin concretarse (KPI de mermas del dashboard).
                'reservas_expiradas' => DB::raw('reservas_expiradas + 1'),
            ]);

        app(AuditoriaService::class)->registrar('AUDITORIA_RESERVA_EXPIRADA', 'Liberación de asientos', [
            'evento_id' => $eventoId,
            'asiento_ids' => $idsLiberados->all(),
            'cantidad' => $idsLiberados->count(),
        ], 'INFO');
    }

    // ───────────────────────── Orden online ─────────────────────────

    /**
     * Crea la Venta 'pendiente' a partir de una reserva vigente: una línea por butaca con precio,
     * comisión y zona congelados, y un acceso (boleto con QR firmado) por butaca. Idempotente: si el
     * usuario ya tiene una orden pendiente vigente con exactamente estas butacas (p. ej. reintento
     * tras fallar Mercado Pago) devuelve esa misma orden en vez de crear otra.
     *
     * @throws CompraException
     */
    public function procesarCompra(User $usuario, int $eventoId, array $asientoIds, string $metodoPago = 'tarjeta', bool $requiereFactura = false): Venta
    {
        $asientoIds = $this->normalizarIds($asientoIds);

        return DB::transaction(function () use ($usuario, $eventoId, $asientoIds, $metodoPago, $requiereFactura) {
            $this->bloquearComprador($usuario);
            $evento = $this->eventoEnVentaOFalla($eventoId, 'Este evento no está disponible para procesar compras en este momento.', bloquear: true);
            $this->exigirLimiteDeOrden($evento, count($asientoIds));
            $ahora = Carbon::now();

            if ($existente = $this->ordenPendienteEquivalente($usuario, $eventoId, $asientoIds, $ahora)) {
                if ((bool) $existente->requiere_factura !== $requiereFactura) {
                    $existente->update(['requiere_factura' => $requiereFactura]);
                }
                if ($existente->metodo_pago !== $metodoPago) {
                    $butacas = AsientoEvento::where('venta_id', $existente->id)->where('estado', 'reservado');
                    if ($metodoPago === 'oxxo') {
                        $this->exigirEfectivo($usuario, $evento, $existente);
                        // El plazo se cuenta desde que nació la orden: cambiar de método no lo renueva.
                        $butacas->update(['reservado_hasta' => $this->limiteEfectivo($evento, Carbon::parse($existente->fecha_venta)), 'lock_version' => DB::raw('lock_version + 1')]);
                    } else {
                        $corto = $ahora->copy()->addMinutes(self::MINUTOS_RESERVA);
                        $butacas->where('reservado_hasta', '>', $corto)->update(['reservado_hasta' => $corto, 'lock_version' => DB::raw('lock_version + 1')]);
                    }
                    $existente->update(['metodo_pago' => $metodoPago]);
                }

                return $existente;
            }

            if ($metodoPago === 'oxxo') {
                $this->exigirEfectivo($usuario, $evento);
            }
            $this->exigirTopePorPersona($usuario, $evento, $asientoIds);

            $lineas = $this->cargarLineas($eventoId, $asientoIds);
            [$montoNeto, $totalComisiones, $montoTotal] = $this->totales($lineas, $evento);

            // RN-11: estado inicial 'pendiente'; el Módulo 5 lo confirma a 'pagado' solo tras la pasarela.
            $venta = Venta::create([
                'usuario_id' => $usuario->id,
                'evento_id' => $eventoId,
                'monto_neto' => $montoNeto,
                'total_comisiones' => $totalComisiones,
                'monto_total' => $montoTotal,
                'estatus_pago' => 'pendiente',
                'metodo_pago' => $metodoPago,
                'requiere_factura' => $requiereFactura,
                'fecha_venta' => $ahora,
            ]);

            // Liga atómicamente SUS butacas reservadas (vigentes y sin otra orden) a esta venta.
            $cambios = ['venta_id' => $venta->id, 'lock_version' => DB::raw('lock_version + 1')];
            if ($metodoPago === 'oxxo') {
                // Efectivo: el pago real puede tardar horas; RN-05 (5 min) no alcanza.
                $cambios['reservado_hasta'] = $this->limiteEfectivo($evento, $ahora);
            }

            $ligadas = AsientoEvento::where('evento_id', $eventoId)
                ->whereIn('asiento_id', $asientoIds)
                ->where('estado', 'reservado')
                ->where('reservado_por_usuario_id', $usuario->id)
                ->where('reservado_hasta', '>=', $ahora)
                ->whereNull('venta_id')
                ->update($cambios);

            if ($ligadas !== count($asientoIds)) {
                throw new CompraException('Tu reserva de asientos ha expirado o no es válida. Vuelve a intentarlo.');
            }

            $this->registrarLineasYAccesos($venta, $evento, $lineas);

            // RN-11/RN-16: las butacas siguen 'reservado'; pasan a 'vendido' solo al confirmarse el pago.
            return $venta;
        }, attempts: 3);
    }

    // ───────────────────────── Efectivo (OXXO) ─────────────────────────

    /**
     * Por qué esta persona no puede pagar en efectivo este evento; null si puede.
     *
     * @return array{codigo:string, mensaje:string}|null
     */
    public function motivoSinEfectivo(User $usuario, Evento $evento, ?Venta $excepto = null): ?array
    {
        if ($usuario->telefono_verificado_at === null) {
            return ['codigo' => 'telefono_no_verificado', 'mensaje' => 'Para pagar en efectivo verifica tu teléfono en «Mi perfil».'];
        }

        $horas = (int) config('kikitick.efectivo_cierre_horas_antes');
        if ($evento->inicio()->lessThan(now()->addHours($horas))) {
            return ['codigo' => 'evento_proximo', 'mensaje' => "El pago en efectivo no está disponible cuando faltan menos de {$horas} horas para el evento."];
        }

        $pendiente = Venta::where('usuario_id', $usuario->id)->where('evento_id', $evento->id)
            ->where('estatus_pago', 'pendiente')->where('metodo_pago', 'oxxo')
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto->id))
            ->whereIn('id', AsientoEvento::where('evento_id', $evento->id)->where('estado', 'reservado')
                ->where('reservado_hasta', '>=', Carbon::now())->whereNotNull('venta_id')->select('venta_id'))
            ->orderByDesc('id')->first();

        return $pendiente
            ? ['codigo' => 'orden_efectivo_pendiente', 'mensaje' => "Ya tienes una orden en efectivo pendiente para este evento ({$pendiente->folio}). Págala o espera a que venza."]
            : null;
    }

    private function exigirEfectivo(User $usuario, Evento $evento, ?Venta $excepto = null): void
    {
        if ($motivo = $this->motivoSinEfectivo($usuario, $evento, $excepto)) {
            throw new CompraException($motivo['mensaje']);
        }
    }

    /** Hasta cuándo se apartan las butacas de una orden en efectivo: nunca más allá del inicio del evento. */
    private function limiteEfectivo(Evento $evento, Carbon $desde): Carbon
    {
        return Carbon::instance($desde->copy()->addHours((int) config('kikitick.efectivo_horas'))
            ->min($evento->inicio()->setTimezone(config('app.timezone'))));
    }

    private function maximoDeBoletos(Evento $evento): int
    {
        return min(self::MAX_BOLETOS_POR_ORDEN, (int) ($evento->max_boletos_por_orden ?: self::MAX_BOLETOS_POR_ORDEN));
    }

    /** El evento puede fijar un máximo menor al tope de la plataforma. */
    private function exigirLimiteDeOrden(Evento $evento, int $cantidad): void
    {
        $max = $this->maximoDeBoletos($evento);
        if ($cantidad > $max) {
            throw new CompraException("Este evento permite máximo {$max} boleto(s) por orden.");
        }
    }

    /** Orden pendiente del mismo usuario cuyas butacas son exactamente estas y siguen vigentes. */
    private function ordenPendienteEquivalente(User $usuario, int $eventoId, array $asientoIds, Carbon $ahora): ?Venta
    {
        $candidatas = Venta::where('usuario_id', $usuario->id)->where('evento_id', $eventoId)
            ->where('estatus_pago', 'pendiente')->orderByDesc('id')->get();

        foreach ($candidatas as $venta) {
            $butacas = AsientoEvento::where('venta_id', $venta->id)->get(['asiento_id', 'estado', 'reservado_hasta']);
            $mismas = $butacas->pluck('asiento_id')->map(fn ($i) => (int) $i)->sort()->values()->all() === $asientoIds;
            $vigentes = $butacas->every(fn ($b) => $b->estado === 'reservado' && $b->reservado_hasta && $b->reservado_hasta->gte($ahora));

            if ($mismas && $vigentes) {
                return $venta;
            }
        }

        return null;
    }

    // ───────────────────────── Confirmación / cancelación ─────────────────────────

    /**
     * Procesa un pago que Mercado Pago aprobó (webhook, retorno del usuario o conciliación, siempre tras re-verificarlo
     * contra la API). Idempotente.
     *
     * Termina SIEMPRE en uno de dos estados: `pagado` con todas sus butacas, o `reembolso_pendiente` con el reembolso
     * registrado (nunca «pagado» sin boleto). Una orden vencida o cancelada se recupera solo si TODAS sus butacas siguen
     * libres y el evento sigue en venta; si no, se devuelve el dinero. Un segundo cobro de la misma orden se reembolsa.
     *
     * @return bool true si esta llamada fue la que dejó la orden pagada (quien llama envía el correo).
     */
    public function confirmarPagoAprobado(Venta $venta, ?string $pagoId = null): bool
    {
        $confirmada = DB::transaction(function () use ($venta, $pagoId) {
            $v = Venta::where('id', $venta->id)->lockForUpdate()->first();

            if (! $v) {
                return false;
            }

            if (! in_array($v->estatus_pago, ['pendiente', 'cancelado', 'fallido'], true)) {
                if ($pagoId !== null && $v->pago_id === null && $v->estatus_pago === 'pagado') {
                    $v->update(['pago_id' => $pagoId]);
                } elseif ($pagoId !== null && $v->pago_id !== null && $v->pago_id !== $pagoId) {
                    app(ReembolsoService::class)->solicitar($v, $pagoId, Reembolso::PAGO_DUPLICADO);
                }

                return false;
            }

            // Tardío: la orden ya se canceló o su apartado venció, aunque la limpieza aún no haya corrido.
            $expira = $v->pagoExpiraAt();
            $tardio = $v->estatus_pago !== 'pendiente' || $expira === null || $expira->isPast();
            $evento = Evento::withTrashed()->find($v->evento_id);
            $motivo = match (true) {
                ! $evento || $evento->trashed() || $evento->estatus === 'cancelado' => Reembolso::EVENTO_CANCELADO,
                $tardio && ($evento->estatus !== 'activo' || $evento->yaComenzo()) => Reembolso::PAGO_TARDIO,
                default => null,
            };
            if ($motivo === null && ! $this->asignarButacas($v)) {
                $motivo = Reembolso::BUTACAS_NO_DISPONIBLES;
            }

            if ($motivo !== null) {
                $this->soltarButacasDe($v);
                Acceso::where('venta_id', $v->id)->update(['estatus' => 'revocado']);
                $v->update(['estatus_pago' => 'reembolso_pendiente', 'pago_id' => $pagoId]);
                app(ReembolsoService::class)->solicitar($v, $pagoId, $motivo);

                return false;
            }

            Acceso::where('venta_id', $v->id)->where('estatus', 'revocado')->update(['estatus' => 'pendiente']);
            // metodo_pago ya quedó fijado al crear la orden (intención real del comprador).
            $v->update(['estatus_pago' => 'pagado', 'pago_id' => $pagoId]);

            // Único lugar donde una Venta online pasa a 'pagado': este log corre exactamente una vez.
            app(AuditoriaService::class)->registrar('AUDITORIA_VENTA_WEB', $tardio ? 'Venta recuperada con un pago tardío' : 'Venta exitosa', [
                'venta_id' => $v->id,
                'usuario_id' => $v->usuario_id,
                'evento_id' => $v->evento_id,
                'monto_total' => (float) $v->monto_total,
                'cantidad_asientos' => (int) DetalleVenta::where('venta_id', $v->id)->sum('cantidad'),
            ], 'INFO');

            return true;
        }, attempts: 3);

        // La pre-factura se sella fuera de la transacción del cobro: un fallo aquí nunca deshace un pago confirmado.
        if ($confirmada) {
            try {
                app(PrefacturaService::class)->sellar($venta);
            } catch (\Throwable $e) {
                Log::error('No se pudo sellar la pre-factura.', ['venta_id' => $venta->id, 'error' => $e->getMessage()]);
            }
        }

        return $confirmada;
    }

    /**
     * Marca vendidas TODAS las butacas de la orden, o ninguna: las que siguen ligadas a ella o quedaron libres. Una
     * butaca que otra persona tiene apartada o comprada nunca se le quita.
     */
    private function asignarButacas(Venta $venta): bool
    {
        $ids = DetalleVenta::where('venta_id', $venta->id)->whereNotNull('asiento_evento_id')->pluck('asiento_evento_id')->unique()->values()->all();
        $esperadas = (int) DetalleVenta::where('venta_id', $venta->id)->sum('cantidad');
        if ($esperadas > 0 && count($ids) < $esperadas) {
            return false;
        }

        $ahora = Carbon::now();
        DB::beginTransaction();   // punto de guardado: si falta una butaca no queda ninguna a medias
        $ganadas = AsientoEvento::whereIn('id', $ids)
            ->where(function ($q) use ($venta, $ahora) {
                $q->where(fn ($p) => $p->where('venta_id', $venta->id)->whereIn('estado', ['reservado', 'disponible']))
                    ->orWhere('estado', 'disponible')
                    ->orWhere(fn ($s) => $s->where('estado', 'reservado')->where('reservado_hasta', '<', $ahora));
            })
            // 'vendido' es terminal: reservado_hasta se limpia para que ningún cleanup lo toque.
            ->update([
                'estado' => 'vendido',
                'venta_id' => $venta->id,
                'reservado_por_usuario_id' => $venta->usuario_id,
                'reservado_hasta' => null,
                'hold_usuario_id' => null,
                'hold_hasta' => null,
                'hold_consecutivos' => 0,
                'lock_version' => DB::raw('lock_version + 1'),
            ]);

        if ($ganadas !== count($ids)) {
            DB::rollBack();

            return false;
        }
        DB::commit();

        return true;
    }

    /** Suelta las butacas apartadas a nombre de una orden (las que otra persona ya tomó no llevan su id). */
    private function soltarButacasDe(Venta $venta): void
    {
        AsientoEvento::where('venta_id', $venta->id)
            ->where('estado', 'reservado')
            ->update([
                'estado' => 'disponible',
                'reservado_por_usuario_id' => null,
                'reservado_hasta' => null,
                'venta_id' => null,
                'lock_version' => DB::raw('lock_version + 1'),
            ]);

        // Residuo: butacas liberadas por expiración que conservaban la etiqueta de esta venta.
        AsientoEvento::where('venta_id', $venta->id)->where('estado', 'disponible')->update(['venta_id' => null]);
    }

    /**
     * Cancela una Venta 'pendiente' abandonada: libera las butacas que seguían reservadas a su
     * nombre, revoca sus accesos y la marca 'cancelado'. Idempotente. Las líneas se conservan
     * como histórico de la orden.
     *
     * @return bool true si esta llamada fue la que efectivamente canceló la Venta.
     */
    public function cancelarVentaPendiente(Venta $venta): bool
    {
        return DB::transaction(function () use ($venta) {
            $ventaBloqueada = Venta::where('id', $venta->id)->lockForUpdate()->first();

            if (! $ventaBloqueada || $ventaBloqueada->estatus_pago !== 'pendiente') {
                return false;
            }

            $ventaBloqueada->update(['estatus_pago' => 'cancelado']);
            Acceso::where('venta_id', $ventaBloqueada->id)->update(['estatus' => 'revocado']);

            $this->soltarButacasDe($ventaBloqueada);

            return true;
        }, attempts: 3);
    }

    // ───────────────────────── Taquilla ─────────────────────────

    /**
     * Venta directa en taquilla (RF-10/RN-09): queda 'pagado' de inmediato, sin pasarela. Usa el mismo
     * UPDATE condicional atómico que la reserva, así que online y taquilla compiten por la misma regla.
     *
     * @throws CompraException
     */
    public function comprarEnTaquilla(User $vendedor, int $eventoId, array $asientoIds, string $metodoPago, ?string $correoComprador = null): Venta
    {
        $asientoIds = $this->normalizarIds($asientoIds);

        return DB::transaction(function () use ($vendedor, $eventoId, $asientoIds, $metodoPago, $correoComprador) {
            $evento = $this->eventoEnVentaOFalla($eventoId, 'Este evento no está disponible para venta en taquilla.', bloquear: true);
            $this->exigirLimiteDeOrden($evento, count($asientoIds));

            $this->liberarReservasExpiradas($eventoId);

            $lineas = $this->cargarLineas($eventoId, $asientoIds);
            // R-01 / RN-09: la venta en taquilla física no cobra comisión de plataforma (ni la del evento ni la de la zona).
            [$montoNeto, $totalComisiones, $montoTotal] = $this->totales($lineas, $evento, exento: true);
            $ahora = Carbon::now();

            $venta = Venta::create([
                'usuario_id' => $vendedor->id,
                'evento_id' => $eventoId,
                'vendido_por_usuario_id' => $vendedor->id,
                // Atribución para el dashboard de personal: quién vendió (arriba) y desde qué caja.
                'taquilla_id' => $vendedor->taquilla_id,
                'monto_neto' => $montoNeto,
                'total_comisiones' => $totalComisiones,
                'monto_total' => $montoTotal,
                'estatus_pago' => 'pagado',
                'metodo_pago' => $metodoPago,
                'fecha_venta' => $ahora,
                'correo_comprador' => $correoComprador,
            ]);

            // Vende de inmediato las butacas libres (o con hold vencido); cualquier otra → conflicto.
            $vendidas = AsientoEvento::where('evento_id', $eventoId)
                ->whereIn('asiento_id', $asientoIds)
                ->where(function ($q) use ($ahora) {
                    $q->where('estado', 'disponible')
                        ->orWhere(fn ($s) => $s->where('estado', 'reservado')->where('reservado_hasta', '<', $ahora));
                })
                ->update([
                    'estado' => 'vendido',
                    'reservado_por_usuario_id' => $vendedor->id,
                    'reservado_hasta' => null,
                    'venta_id' => $venta->id,
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);

            if ($vendidas !== count($asientoIds)) {
                throw new CompraException('Uno o más asientos seleccionados ya están ocupados o reservados.');
            }

            $this->registrarLineasYAccesos($venta, $evento, $lineas, exento: true);

            return $venta;
        }, attempts: 3);
    }

    // ───────────────────────── Helpers ─────────────────────────

    /** @return array<int,int> ids únicos, enteros y ordenados */
    private function normalizarIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        if (! $ids) {
            throw new CompraException('Selecciona al menos un asiento.');
        }

        return $ids;
    }

    /** Evento activo, con plano y que aún no empieza. Con `bloquear`, una cancelación simultánea espera a esta venta. */
    private function eventoEnVentaOFalla(int $eventoId, string $mensaje, bool $bloquear = false): Evento
    {
        $evento = Evento::when($bloquear, fn ($q) => $q->sharedLock())->find($eventoId);

        if (! $evento || $evento->estatus !== 'activo' || ! $evento->layout_id) {
            throw new CompraException($mensaje);
        }
        if ($evento->yaComenzo()) {
            throw new CompraException('La venta de este evento ya cerró: la función ya comenzó o terminó.');
        }

        return $evento;
    }

    /**
     * Butacas del evento con su zona y tarifa VIGENTES. Una butaca sin zona, o cuya zona no tiene
     * tarifa mayor a 0, no existe para la venta: jamás se puede vender gratis.
     *
     * @return Collection<int,object>
     *
     * @throws CompraException
     */
    private function cargarLineas(int $eventoId, array $asientoIds): Collection
    {
        $filas = DB::table('asientos_evento as ae')
            ->join('asientos as a', 'a.id', '=', 'ae.asiento_id')
            ->join('zonas_evento as ze', 'ze.id', '=', 'ae.zona_evento_id')
            ->where('ae.evento_id', $eventoId)
            ->whereIn('ae.asiento_id', $asientoIds)
            ->where('ze.precio_base', '>', 0)
            ->orderBy('ae.asiento_id')
            ->get([
                'ae.id as asiento_evento_id', 'ae.asiento_id', 'a.fila', 'a.numero',
                'ze.id as zona_id', 'ze.nombre as zona_nombre', 'ze.precio_base', 'ze.comision_unitaria as comision_zona',
            ]);

        if ($filas->count() !== count($asientoIds)) {
            throw new CompraException('Uno o más asientos seleccionados no están disponibles para la venta (no existen, no tienen zona o su zona no tiene tarifa).');
        }

        return $filas;
    }

    /** @return array{0:float,1:float,2:float} [neto, comisiones, total] */
    private function totales(Collection $lineas, Evento $evento, bool $exento = false): array
    {
        $neto = round((float) $lineas->sum(fn ($l) => (float) $l->precio_base), 2);
        $comisiones = $exento ? 0.0 : round($lineas->sum(fn ($l) => $evento->comisionPorBoleto((float) $l->precio_base, (float) $l->comision_zona)), 2);

        return [$neto, $comisiones, round($neto + $comisiones, 2)];
    }

    /** Una línea por butaca (precio/comisión/zona congelados) + un boleto (acceso) firmado por butaca. */
    private function registrarLineasYAccesos(Venta $venta, Evento $evento, Collection $lineas, bool $exento = false): void
    {
        foreach ($lineas as $l) {
            $detalle = DetalleVenta::create([
                'venta_id' => $venta->id,
                'evento_id' => $evento->id,
                'asiento_evento_id' => $l->asiento_evento_id,
                'zona_evento_id' => $l->zona_id,
                'zona_nombre' => $l->zona_nombre,
                'precio_unitario' => $l->precio_base,
                // Comisión efectiva de ESTE boleto (RN-21, % del precio; congelada en la línea).
                'comision_unitaria' => $exento ? 0.0 : $evento->comisionPorBoleto((float) $l->precio_base, (float) $l->comision_zona),
                'cantidad' => 1,
                'subtotal' => $l->precio_base,
            ]);

            $token = (string) Str::uuid();

            Acceso::create([
                'venta_id' => $venta->id,
                'detalle_venta_id' => $detalle->id,
                'asiento_evento_id' => $l->asiento_evento_id,
                'clave_evento' => (string) $evento->id,
                'numero_control' => strtoupper(Str::random(10)),
                'hash_seguridad' => AccesoSeguridad::firmar($venta->id, $evento->id, (int) $l->asiento_evento_id, $token),
                'token_qr' => $token,
                'seccion_pasillo' => $l->zona_nombre,
                'fila_palco' => $l->fila,
                'numero_asiento' => (string) $l->numero,
                'estatus' => 'pendiente',
            ]);
        }
    }
}
