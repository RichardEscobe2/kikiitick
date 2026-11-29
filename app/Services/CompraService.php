<?php

namespace App\Services;

use App\Exceptions\CompraException;
use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\DetalleVenta;
use App\Models\Evento;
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

    /**
     * Ventana de gracia para pagos en efectivo (OXXO/SPEI): el pago puede tardar horas en tienda,
     * así que los asientos deben permanecer apartados, no liberarse a los 5 minutos de RN-05.
     */
    private const HORAS_RESERVA_EFECTIVO = 24;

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
     * @return array{evento: Evento, asientos: list<array<string,mixed>>, expira_en: Carbon, segundos_restantes: int}|null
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
        ];
    }

    public function reservarAsientos(User $usuario, int $eventoId, array $asientoIds): array
    {
        $asientoIds = $this->normalizarIds($asientoIds);
        $evento = $this->eventoActivoOFalla($eventoId, 'Este evento no está disponible para reservas en este momento.');
        $this->exigirLimiteDeOrden($evento, count($asientoIds));

        $expiraEn = DB::transaction(function () use ($usuario, $eventoId, $asientoIds) {
            $this->liberarReservasExpiradas($eventoId);
            $this->cargarLineas($eventoId, $asientoIds); // valida: existen, tienen zona y tarifa > 0

            $ahora = Carbon::now();
            $expiraEn = $ahora->copy()->addMinutes(self::MINUTOS_RESERVA);

            // UPDATE atómico: solo gana butacas libres, con hold vencido, o con hold PROPIO sin orden ligada.
            $ganadas = AsientoEvento::where('evento_id', $eventoId)
                ->whereIn('asiento_id', $asientoIds)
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
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);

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

        return [
            'message' => 'Asientos reservados temporalmente por '.self::MINUTOS_RESERVA.' minutos.',
            'expira_en' => $expiraEn->toIso8601String(),
            'tiempo_limite_seg' => self::MINUTOS_RESERVA * 60,
        ];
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
            $evento = $this->eventoActivoOFalla($eventoId, 'Este evento no está disponible para procesar compras en este momento.');
            $this->exigirLimiteDeOrden($evento, count($asientoIds));
            $ahora = Carbon::now();

            if ($existente = $this->ordenPendienteEquivalente($usuario, $eventoId, $asientoIds, $ahora)) {
                if ((bool) $existente->requiere_factura !== $requiereFactura) {
                    $existente->update(['requiere_factura' => $requiereFactura]);
                }
                if ($existente->metodo_pago !== $metodoPago) {
                    $existente->update(['metodo_pago' => $metodoPago]);
                    if ($metodoPago === 'oxxo') {
                        AsientoEvento::where('venta_id', $existente->id)->where('estado', 'reservado')
                            ->update(['reservado_hasta' => $ahora->copy()->addHours(self::HORAS_RESERVA_EFECTIVO), 'lock_version' => DB::raw('lock_version + 1')]);
                    }
                }

                return $existente;
            }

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
                $cambios['reservado_hasta'] = $ahora->copy()->addHours(self::HORAS_RESERVA_EFECTIVO);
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

    /** El evento puede fijar un máximo por orden menor al tope de la plataforma. */
    private function exigirLimiteDeOrden(Evento $evento, int $cantidad): void
    {
        $max = min(self::MAX_BOLETOS_POR_ORDEN, (int) ($evento->max_boletos_por_orden ?: self::MAX_BOLETOS_POR_ORDEN));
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
     * Confirma una Venta cuyo pago aprobó Mercado Pago (webhook, retorno del usuario o conciliación,
     * siempre tras re-verificar el pago contra la API). Idempotente: si ya estaba 'pagado' no hace
     * nada y devuelve false para no reenviar el correo.
     *
     * Las butacas se venden SOLO si siguen ligadas a esta venta (reservadas, o liberadas por expiración
     * sin que nadie las tomara). Si otro comprador ya las tomó, esa butaca no se le quita; el boleto
     * perdido se revoca (para no admitir doble entrada) y se deja AUDITORIA_VENTA_CONFLICTO para el
     * reembolso manual.
     *
     * @return bool true si esta llamada fue la que efectivamente confirmó el pago.
     */
    public function confirmarPagoAprobado(Venta $venta): bool
    {
        $confirmada = DB::transaction(function () use ($venta) {
            $ventaBloqueada = Venta::where('id', $venta->id)->lockForUpdate()->first();

            if (! $ventaBloqueada || $ventaBloqueada->estatus_pago === 'pagado') {
                return false;
            }

            $esperadas = (int) DetalleVenta::where('venta_id', $ventaBloqueada->id)->sum('cantidad');

            // 'vendido' es terminal: reservado_hasta se limpia para que ningún cleanup lo toque.
            AsientoEvento::where('venta_id', $ventaBloqueada->id)
                ->whereIn('estado', ['reservado', 'disponible'])
                ->update([
                    'estado' => 'vendido',
                    'reservado_hasta' => null,
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);

            $propias = AsientoEvento::where('venta_id', $ventaBloqueada->id)->where('estado', 'vendido')->pluck('id');

            if ($esperadas > 0 && $propias->count() < $esperadas) {
                $perdidos = Acceso::where('venta_id', $ventaBloqueada->id)
                    ->whereNotNull('asiento_evento_id')->whereNotIn('asiento_evento_id', $propias)->get();

                Acceso::whereIn('id', $perdidos->pluck('id'))->update(['estatus' => 'revocado']);

                app(AuditoriaService::class)->registrar('AUDITORIA_VENTA_CONFLICTO', 'Pago confirmado con butacas ya tomadas por otro comprador', [
                    'venta_id' => $ventaBloqueada->id,
                    'usuario_id' => $ventaBloqueada->usuario_id,
                    'evento_id' => $ventaBloqueada->evento_id,
                    'monto_total' => (float) $ventaBloqueada->monto_total,
                    'butacas_perdidas' => $perdidos->pluck('asiento_evento_id')->all(),
                    'accion' => 'Boletos revocados; requiere reembolso manual.',
                ], 'WARN');
            }

            // metodo_pago ya quedó fijado al crear la orden (intención real del comprador).
            $ventaBloqueada->update(['estatus_pago' => 'pagado']);

            // Único lugar donde una Venta online pasa a 'pagado': este log corre exactamente una vez.
            app(AuditoriaService::class)->registrar('AUDITORIA_VENTA_WEB', 'Venta exitosa', [
                'venta_id' => $ventaBloqueada->id,
                'usuario_id' => $ventaBloqueada->usuario_id,
                'evento_id' => $ventaBloqueada->evento_id,
                'monto_total' => (float) $ventaBloqueada->monto_total,
                'cantidad_asientos' => $esperadas,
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

            // Solo libera butacas que SIGUEN 'reservado' a nombre de esta venta (si alguien más las
            // tomó tras expirar, ya no llevan este venta_id y este UPDATE no las toca).
            AsientoEvento::where('venta_id', $ventaBloqueada->id)
                ->where('estado', 'reservado')
                ->update([
                    'estado' => 'disponible',
                    'reservado_por_usuario_id' => null,
                    'reservado_hasta' => null,
                    'venta_id' => null,
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);

            // Residuo: butacas liberadas por expiración que conservaban la etiqueta de esta venta.
            AsientoEvento::where('venta_id', $ventaBloqueada->id)->update(['venta_id' => null]);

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
    public function comprarEnTaquilla(User $vendedor, int $eventoId, array $asientoIds, string $metodoPago): Venta
    {
        $asientoIds = $this->normalizarIds($asientoIds);

        return DB::transaction(function () use ($vendedor, $eventoId, $asientoIds, $metodoPago) {
            $evento = Evento::find($eventoId);
            if (! $evento || $evento->estatus !== 'activo' || ! $evento->layout_id) {
                throw new CompraException('Este evento no está disponible para venta en taquilla.');
            }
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

    private function eventoActivoOFalla(int $eventoId, string $mensaje): Evento
    {
        $evento = Evento::find($eventoId);

        if (! $evento || $evento->estatus !== 'activo' || ! $evento->layout_id) {
            throw new CompraException($mensaje);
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
