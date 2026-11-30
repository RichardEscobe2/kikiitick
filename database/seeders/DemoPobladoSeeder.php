<?php

namespace Database\Seeders;

use App\Models\Acceso;
use App\Models\AsientoEvento;
use App\Models\DatosFiscales;
use App\Models\Evento;
use App\Models\Suscripcion;
use App\Models\Taquilla;
use App\Models\Teatro;
use App\Models\User;
use App\Models\Venta;
use App\Services\ArqueoTaquillaService;
use App\Services\CompraService;
use App\Services\PrefacturaService;
use App\Support\ClaveDeSiembra;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Datos de DEMOSTRACIÓN para ver el sistema poblado: un segundo organizador con 2 recintos, eventos pasados y próximos,
 * ventas en taquilla y en línea, accesos validados en puerta y cortes de caja.
 *
 * Solo AÑADE datos (no borra ni modifica los existentes) y no se ejecuta con la siembra normal:
 *
 *   php artisan db:seed --class=DemoPobladoSeeder            (en producción, además `--force`)
 *
 * Las ventas pasan por los mismos servicios que el sistema (reserva, orden, confirmación, taquilla y corte), con el reloj
 * puesto en la fecha simulada. Las ventas en línea son SIMULADAS: no existe ningún cobro en Mercado Pago ni se envían correos.
 * Requiere la siembra base (administrador y cliente).
 */
class DemoPobladoSeeder extends DatabaseSeeder
{
    public const ORGANIZADOR = 'ricardoescobedopereda+organizador2@gmail.com';

    /** Personal del segundo organizador: cada cuenta toma su contraseña del entorno (App\Support\ClaveDeSiembra). */
    public const CAJEROS = ['ricardoescobedopereda+taquilla2@gmail.com', 'ricardoescobedopereda+taquilla3@gmail.com'];

    public const PUERTA = 'ricardoescobedopereda+acceso2@gmail.com';

    private const COMPRADORES = ['Mariana Torres', 'Jorge Ramírez', 'Daniela Cruz', 'Luis Hernández', 'Fernanda Ruiz', 'Carlos Mendoza'];

    public function run(): void
    {
        if (User::withTrashed()->where('correo', self::ORGANIZADOR)->exists()) {
            $this->command?->warn('Los datos de demostración ya existen: no se hace nada.');

            return;
        }

        $admin = User::where('rol', 'admin')->orderBy('id')->first();
        $cliente = User::where('correo', self::USUARIOS_BASE[3][0])->first();
        if (! $admin || ! $cliente) {
            throw new RuntimeException('Ejecuta primero la siembra base (`php artisan db:seed`).');
        }

        ClaveDeSiembra::paraCuentas([self::ORGANIZADOR, ...self::CAJEROS, self::PUERTA]); // falla antes de escribir

        $hoy = Carbon::now();
        mt_srand(2026);   // reproducible

        try {
            DB::transaction(fn () => $this->poblar($hoy, $admin, $cliente));
        } finally {
            Carbon::setTestNow();
            mt_srand();
        }

        $this->command?->info('Demostración lista: '.self::ORGANIZADOR);
    }

    private function poblar(Carbon $hoy, User $admin, User $cliente): void
    {
        // Todo el montaje (suscripción, recintos y publicación) ocurre hace 40 días.
        Carbon::setTestNow($hoy->copy()->subDays(40));

        $organizador = $this->cuenta(self::ORGANIZADOR, 'Espectáculos del Valle', 'organizador', ['estatus_organizador' => 'aprobado', 'telefono' => '5555987654']);

        $foro = $this->crearRecinto($organizador, [
            'nombre' => 'La Teatrería', 'ubicacion' => 'Tabasco 152, Roma Norte, Cuauhtémoc, CDMX', 'ciudad' => 'Ciudad de México', 'telefono' => '595 100 2000',
            'filas_totales' => 12, 'asientos_por_fila' => 18, 'pasillos_slots' => [5, 12], 'posicion_escenario' => 'arriba',
        ], [
            ['nombre_zona' => 'Diamante', 'nivel_proximidad' => '1x', 'fila_inicio' => 'A', 'fila_fin' => 'C'],
            ['nombre_zona' => 'Preferente', 'nivel_proximidad' => '2x', 'fila_inicio' => 'D', 'fila_fin' => 'H'],
            ['nombre_zona' => 'General', 'nivel_proximidad' => '3x', 'fila_inicio' => 'I', 'fila_fin' => 'L'],
        ]);
        $arena = $this->crearRecinto($organizador, [
            'nombre' => 'Arena López Mateos', 'ubicacion' => 'C. Emilio Cárdenas 28, Tlalnepantla Centro, Méx.', 'ciudad' => 'Tlalnepantla', 'telefono' => '55 5800 3000',
            'filas_totales' => 14, 'asientos_por_fila' => 16, 'pasillos_slots' => [], 'posicion_escenario' => 'centro',
        ], [
            ['nombre_zona' => 'Ringside', 'nivel_proximidad' => '1x', 'fila_inicio' => 'A', 'fila_fin' => 'D'],
            ['nombre_zona' => 'Preferencia', 'nivel_proximidad' => '2x', 'fila_inicio' => 'E', 'fila_fin' => 'J'],
            ['nombre_zona' => 'Gradas', 'nivel_proximidad' => '3x', 'fila_inicio' => 'K', 'fila_fin' => 'N'],
        ]);

        $suscripcion = Suscripcion::create([
            'usuario_id' => $organizador->id, 'monto_anual' => 36000.00, 'comision_por_boleto' => 25.00, 'comision_porcentaje' => 6,
            'meses_contrato' => 12, 'vigente_desde' => today(), 'vigente_hasta' => today()->addYear(), 'estatus' => 'activa',
        ]);
        Teatro::where('usuario_id', $organizador->id)->update(['suscripcion_id' => $suscripcion->id]);
        $fiscales = ['razon_social' => 'Espectáculos del Valle SA de CV', 'rfc' => 'EVA010101AB2', 'domicilio_fiscal' => 'Calle Nezahualcóyotl 215, Texcoco', 'codigo_postal_fiscal' => '56100'];
        DatosFiscales::create(['usuario_id' => $organizador->id, 'rfc' => $fiscales['rfc'], 'razon_social' => $fiscales['razon_social'], 'regimen_fiscal' => '601', 'codigo_postal' => '56100', 'uso_cfdi' => 'G03', 'correo_facturacion' => $organizador->correo]);
        $this->crearExpediente($organizador, $admin, $suscripcion, $fiscales);

        $cajas = [];
        foreach ([[$foro, 'Taquilla Foro', 'Cajera Foro'], [$arena, 'Taquilla Arena', 'Cajero Arena']] as $i => [$recinto, $caja, $nombre]) {
            $taquilla = Taquilla::create(['teatro_id' => $recinto->id, 'nombre' => $caja, 'activa' => true]);
            $cajas[$recinto->id] = $this->cuenta(self::CAJEROS[$i], $nombre, 'vendedor', ['organizador_padre_id' => $organizador->id, 'taquilla_id' => $taquilla->id]);
        }
        $puerta = $this->cuenta(self::PUERTA, 'Acceso Valle', 'acceso', ['organizador_padre_id' => $organizador->id]);

        // Compradores de relleno: contraseña aleatoria, nadie inicia sesión con ellos.
        $compradores = [$cliente];
        foreach (self::COMPRADORES as $i => $nombre) {
            $comprador = $this->cuenta('ricardoescobedopereda+comprador'.($i + 1).'@gmail.com', $nombre, 'cliente', ['contrasena' => Hash::make(Str::random(32))]);
            $comprador->forceFill(['telefono_verificado_at' => now()])->save();   // quien paga en OXXO lo necesita
            $compradores[] = $comprador;
        }

        // [recinto, título, categoría, días respecto a hoy, ocupación objetivo %, imagen, precios por zona]
        $foroP = ['Diamante' => 850.0, 'Preferente' => 520.0, 'General' => 280.0];
        $arenaP = ['Ringside' => 700.0, 'Preferencia' => 420.0, 'Gradas' => 220.0];
        $plan = [
            [$foro, 'Noche de Boleros', 'Concierto', -21, 72, '1511671782779-c97d3d27a1d4', $foroP],
            [$arena, 'Función Estelar de Box', 'Deportes', -12, 66, '1549719386-74dfcbf7dbed', $arenaP],
            [$foro, 'Comedia en La Teatrería', 'StandUp', -4, 58, '1585699324551-f6c309eedeca', $foroP],
            [$foro, 'Festival de Jazz del Valle', 'Festival', 6, 41, '1415201364774-f6f0bb35f28f', $foroP],
            [$arena, 'Lucha Libre: Revancha', 'Deportes', 11, 34, '1517649763962-0c623066013b', $arenaP],
            [$foro, 'Teatro Infantil: El Principito', 'Infantil', 19, 22, '1503095396549-807759245b35', $foroP],
            [$arena, 'Concierto de Rock Regional', 'Concierto', 27, 16, '1470229722913-7c0e2dbbafd3', $arenaP],
            [$foro, 'Conferencia de Emprendimiento', 'Conferencia', 38, 9, '1540575467063-178a50c2df87', $foroP],
        ];

        $eventos = [];
        foreach ($plan as [$recinto, $titulo, $categoria, $dias, $ocupacion, $imagen, $precios]) {
            $eventos[] = [$this->crearEvento($recinto, [
                'titulo' => $titulo, 'subtitulo' => 'Evento de demostración', 'descripcion' => 'Evento de demostración de KikiiTick.',
                'categoria' => $categoria, 'duracion_minutos' => 120, 'clasificacion' => 'Público general',
                'imagen_url' => "https://images.unsplash.com/photo-{$imagen}?auto=format&fit=crop&w=800&q=80",
                'fecha_hora' => $hoy->copy()->addDays($dias)->setTime(20, 0),
            ], $precios), $recinto, $dias, $ocupacion];
        }

        foreach ($eventos as [$evento, $recinto, $dias, $ocupacion]) {
            $this->vender($evento, $cajas[$recinto->id], $compradores, $hoy, $dias, $ocupacion);
            if ($dias < 0) {
                $this->cerrarEvento($evento, $puerta);
            }
        }

        $this->cortarCajas($organizador, array_values($cajas), $hoy);
    }

    private function cuenta(string $correo, string $nombre, string $rol, array $extra = []): User
    {
        return User::create($extra + [
            'correo' => $correo, 'nombre' => $nombre, 'rol' => $rol, 'correo_verificado_at' => now(),
            'contrasena' => $extra['contrasena'] ?? Hash::make(ClaveDeSiembra::para(ClaveDeSiembra::alias($correo))),
        ]);
    }

    /** Reparte órdenes en línea y de taquilla en los días previos al evento (o hasta hoy) hasta la ocupación objetivo. */
    private function vender(Evento $evento, User $cajero, array $compradores, Carbon $hoy, int $dias, int $ocupacion): void
    {
        $compras = app(CompraService::class);
        $libres = AsientoEvento::where('evento_id', $evento->id)->where('estado', 'disponible')->whereNotNull('zona_evento_id')->pluck('asiento_id')->all();
        shuffle($libres);
        $porVender = (int) round(count($libres) * $ocupacion / 100);
        // Ventana de venta: los últimos 8 días antes del evento; para los próximos, los últimos 8 días hasta hoy.
        $hasta = min($dias, 0);

        // Tope por persona y evento: lo que cada comprador lleva en este evento.
        $llevan = [];
        $tope = min(CompraService::MAX_BOLETOS_POR_ORDEN, (int) ($evento->max_boletos_por_orden ?: CompraService::MAX_BOLETOS_POR_ORDEN));

        while ($porVender > 0) {
            $n = min($porVender, mt_rand(1, 5));
            $ids = array_splice($libres, 0, $n);
            $porVender -= $n;
            $this->ponerReloj($hoy, $hasta - mt_rand(0, 7));

            $conCupo = array_values(array_filter($compradores, fn (User $c) => ($llevan[$c->id] ?? 0) + count($ids) <= $tope));

            if (mt_rand(1, 100) <= 45 || $conCupo === []) {
                $compras->comprarEnTaquilla($cajero, $evento->id, $ids, mt_rand(1, 100) <= 65 ? 'efectivo' : 'tarjeta_fisica');

                continue;
            }

            $comprador = $conCupo[mt_rand(0, count($conCupo) - 1)];
            $factura = $comprador->datosFiscales()->exists() && mt_rand(1, 100) <= 25;
            $compras->reservarAsientos($comprador, $evento->id, $ids);
            $efectivo = mt_rand(1, 100) > 80 && $compras->motivoSinEfectivo($comprador, $evento) === null;
            $venta = $compras->procesarCompra($comprador, $evento->id, $ids, $efectivo ? 'oxxo' : 'tarjeta', $factura);
            app(PrefacturaService::class)->registrarSolicitud($venta);
            // Una de cada diez órdenes en línea se abandona: aparece como venta cancelada y libera sus butacas.
            if (mt_rand(1, 10) === 1) {
                $compras->cancelarVentaPendiente($venta);
            } else {
                $compras->confirmarPagoAprobado($venta);
                $llevan[$comprador->id] = ($llevan[$comprador->id] ?? 0) + count($ids);
            }
        }
    }

    /** Hora de mostrador del día indicado; hoy, siempre en el pasado y sin cambiar de día. */
    private function ponerReloj(Carbon $hoy, int $dia): void
    {
        $momento = $hoy->copy()->addDays($dia)->setTime(mt_rand(10, 20), mt_rand(0, 59));
        if ($momento->greaterThanOrEqualTo($hoy)) {
            $momento = $hoy->copy()->subSeconds(mt_rand(60, max(61, (int) $hoy->copy()->startOfDay()->diffInSeconds($hoy))));
        }
        Carbon::setTestNow($momento->max($hoy->copy()->addDays($dia)->startOfDay()));
    }

    /** Evento ya celebrado: la mayoría de sus boletos pasó por la puerta y queda finalizado. */
    private function cerrarEvento(Evento $evento, User $puerta): void
    {
        $inicio = $evento->fecha_hora instanceof Carbon ? $evento->fecha_hora : Carbon::parse($evento->fecha_hora);
        $boletos = Acceso::whereIn('venta_id', Venta::where('evento_id', $evento->id)->where('estatus_pago', 'pagado')->pluck('id'))->pluck('id');
        foreach ($boletos as $id) {
            if (mt_rand(1, 100) <= 86) {
                Acceso::whereKey($id)->update(['estatus' => 'validado', 'escaneado_at' => $inicio->copy()->subMinutes(mt_rand(2, 75)), 'validado_por_usuario_id' => $puerta->id]);
            }
        }
        $evento->update(['estatus' => 'finalizado']);
    }

    /**
     * Cierra los cortes de los días pasados, con algún sobrante o faltante. Quedan SIN cortar el último día pasado de cada
     * caja y el día de hoy, para poder probar el cierre desde la pantalla.
     *
     * @param  list<User>  $cajeros
     */
    private function cortarCajas(User $organizador, array $cajeros, Carbon $hoy): void
    {
        $arqueo = app(ArqueoTaquillaService::class);

        foreach ($cajeros as $cajero) {
            $dias = Venta::where('vendido_por_usuario_id', $cajero->id)->where('estatus_pago', 'pagado')->where('fecha_venta', '<', $hoy->copy()->startOfDay())
                ->orderBy('fecha_venta')->pluck('fecha_venta')->map(fn ($f) => Carbon::parse($f)->toDateString())->unique()->values();

            foreach ($dias->slice(0, -1) as $fecha) {
                Carbon::setTestNow(Carbon::parse($fecha, config('app.timezone'))->setTime(21, 30));
                $esperado = (float) $arqueo->resumenDelDia($cajero, Carbon::now())['efectivo'];
                [$diferencia, $nota] = match (mt_rand(1, 8)) {
                    1 => [-50.0, 'Faltante al contar: se revisa con el cajero.'],
                    2 => [20.0, 'Sobrante por cambio no entregado.'],
                    default => [0.0, null],
                };
                $arqueo->cerrarCorte($organizador, [
                    'fecha' => $fecha, 'taquilla_id' => $cajero->taquilla_id, 'vendedor_id' => $cajero->id,
                    'efectivo_contado' => max(0, $esperado + $diferencia), 'observaciones' => $nota,
                ]);
            }
        }
    }
}
