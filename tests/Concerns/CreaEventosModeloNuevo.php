<?php

namespace Tests\Concerns;

use App\Models\Asiento;
use App\Models\Evento;
use App\Models\Suscripcion;
use App\Models\Teatro;
use App\Models\User;
use App\Models\ZonaEvento;
use App\Services\EventoComercialService;
use App\Services\LayoutRecintoService;
use App\Services\SuscripcionService;

/**
 * Construye, con los servicios reales, un evento del modelo por evento listo para vender:
 * recinto con plano (escenario + filas A.. de butacas), una zona con tarifa asignada a todas las
 * butacas y evento publicado (activo).
 */
trait CreaEventosModeloNuevo
{
    /**
     * @return array{organizador:User, teatro:Teatro, evento:Evento, zona:ZonaEvento, asientoIds:array<int,int>}
     */
    protected function crearEventoVendible(int $filas = 2, int $porFila = 3, float $precio = 300, float $comision = 10, ?User $organizador = null, string $nombreZona = 'General'): array
    {
        $organizador ??= User::factory()->organizador()->create();
        $this->suscripcionVigente($organizador);

        $teatro = Teatro::create([
            'usuario_id' => $organizador->id, 'nombre' => 'Foro Compra', 'ubicacion' => 'CDMX',
            'capacidad_total' => $filas * $porFila,
        ]);
        app(LayoutRecintoService::class)->crearInicial($teatro, ['tipo' => 'frontal', 'filas' => $filas, 'asientos_por_fila' => $porFila]);
        $teatro->refresh();

        $evento = Evento::create([
            'teatro_id' => $teatro->id, 'layout_id' => $teatro->layout_activo_id, 'titulo' => 'Evento Compra',
            'imagen_url' => 'https://example.com/x.jpg', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(5),
            'comision_por_boleto' => $comision, 'estatus' => 'borrador',
        ]);

        $svc = app(EventoComercialService::class);
        $svc->inicializarInventario($evento);
        $zona = $svc->crearZona($evento, ['nombre' => $nombreZona, 'nivel_proximidad' => '2x', 'precio_base' => $precio]);
        $svc->asignar($evento, [['zona_evento_id' => $zona->id, 'filas' => range('A', chr(ord('A') + $filas - 1))]]);
        $evento = $svc->publicar($evento);

        $asientoIds = Asiento::where('layout_id', $evento->layout_id)->where('tipo', 'asiento')
            ->orderBy('fila_idx')->orderBy('col_idx')->pluck('id')->all();

        return compact('organizador', 'teatro', 'evento', 'zona', 'asientoIds');
    }

    /** Publicar exige la renta anual al corriente. */
    protected function suscripcionVigente(User $organizador): Suscripcion
    {
        return app(SuscripcionService::class)->vigenteDe($organizador) ?? Suscripcion::create([
            'usuario_id' => $organizador->id, 'monto_anual' => 12000, 'comision_por_boleto' => 10, 'comision_porcentaje' => 6,
            'meses_contrato' => 12, 'vigente_desde' => today()->subDay(), 'vigente_hasta' => today()->addYear(), 'estatus' => 'activa',
        ]);
    }
}
