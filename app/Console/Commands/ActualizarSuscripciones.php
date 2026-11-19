<?php

namespace App\Console\Commands;

use App\Services\SuscripcionService;
use Illuminate\Console\Command;

/** Marca las suscripciones `por_vencer` (a 30 días) y `vencida` (pasada la fecha). Idempotente. */
class ActualizarSuscripciones extends Command
{
    protected $signature = 'suscripciones:actualizar';

    protected $description = 'Actualiza el estatus de las suscripciones anuales según su vigencia (por_vencer a 30 días, vencida al pasar la fecha).';

    public function handle(SuscripcionService $suscripciones): int
    {
        $c = $suscripciones->actualizarEstatus();
        $this->info("Suscripciones: {$c['por_vencer']} por vencer, {$c['vencidas']} vencidas.");

        return self::SUCCESS;
    }
}
