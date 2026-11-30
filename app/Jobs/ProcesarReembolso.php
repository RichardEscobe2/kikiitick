<?php

namespace App\Jobs;

use App\Models\Reembolso;
use App\Services\ReembolsoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Envía un reembolso a Mercado Pago. Si falla, la tarea programada `kikiitick:reembolsos` lo reintenta. */
class ProcesarReembolso implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reembolsoId) {}

    public function handle(ReembolsoService $reembolsos): void
    {
        if ($r = Reembolso::find($this->reembolsoId)) {
            $reembolsos->procesar($r);
        }
    }
}
