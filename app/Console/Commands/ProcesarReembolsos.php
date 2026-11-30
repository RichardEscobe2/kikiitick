<?php

namespace App\Console\Commands;

use App\Models\Reembolso;
use App\Services\ReembolsoService;
use Illuminate\Console\Command;

/** Reintenta los reembolsos pendientes; lista los que faltan y cierra los devueltos a mano. */
class ProcesarReembolsos extends Command
{
    protected $signature = 'kikiitick:reembolsos {--listar : Muestra los reembolsos sin completar} {--marcar-devuelto= : Id de un reembolso que ya se devolvió a mano}';

    protected $description = 'Envía a Mercado Pago los reembolsos pendientes; con --marcar-devuelto cierra uno hecho en mostrador o en el panel.';

    public function handle(ReembolsoService $servicio): int
    {
        if ($id = $this->option('marcar-devuelto')) {
            $r = Reembolso::find($id);
            if (! $r) {
                $this->error("No existe el reembolso #{$id}.");

                return self::FAILURE;
            }
            $this->info($servicio->marcarDevuelto($r) ? "Reembolso #{$r->id} marcado como devuelto." : "El reembolso #{$r->id} ya estaba completado.");

            return self::SUCCESS;
        }

        if ($this->option('listar')) {
            $filas = Reembolso::where('estado', '!=', 'completado')->orderBy('id')->get();
            $this->table(['Id', 'Venta', 'Monto', 'Motivo', 'Método', 'Estado', 'Intentos', 'Último error'],
                $filas->map(fn (Reembolso $r) => [$r->id, $r->venta_id, $r->monto, $r->motivo, $r->metodo, $r->estado, $r->intentos, $r->ultimo_error]));

            return self::SUCCESS;
        }

        $pendientes = Reembolso::where('estado', 'pendiente')->orderBy('id')->limit(100)->get();
        $pendientes->each(fn (Reembolso $r) => $servicio->procesar($r));
        $hechos = Reembolso::whereKey($pendientes->modelKeys())->where('estado', 'completado')->count();
        $this->info("Reembolsos: {$hechos} completado(s) de {$pendientes->count()} pendiente(s).");

        return self::SUCCESS;
    }
}
