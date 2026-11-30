<?php

namespace App\Console\Commands;

use App\Models\Evento;
use App\Services\AuditoriaService;
use Illuminate\Console\Command;

/** Finaliza los eventos activos cuya función ya terminó (inicio + duración + margen de puerta). Idempotente. */
class FinalizarEventosVencidos extends Command
{
    protected $signature = 'kikiitick:finalizar-eventos-vencidos';

    protected $description = 'Pasa a «finalizado» los eventos activos que ya terminaron.';

    public function handle(AuditoriaService $auditoria): int
    {
        $finalizados = Evento::where('estatus', 'activo')->where('fecha_hora', '<=', Evento::ahoraLocal())->get()
            ->filter(fn (Evento $e) => $e->yaTermino())
            ->each(function (Evento $e) use ($auditoria) {
                $e->update(['estatus' => 'finalizado']);
                $auditoria->registrar('AUDITORIA_EVENTO_FINALIZADO', 'Evento finalizado automáticamente', ['evento_id' => $e->id], 'INFO', null, 'evento', $e->id);
            });

        $this->info("Eventos finalizados: {$finalizados->count()}.");

        return self::SUCCESS;
    }
}
