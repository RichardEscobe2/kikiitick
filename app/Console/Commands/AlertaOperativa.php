<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AvisoDePago;
use App\Services\AuditoriaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/** Avisa a los administradores de un problema de operación (lo invoca `deploy/monitor/vigilar.sh` en el servidor). */
class AlertaOperativa extends Command
{
    protected $signature = 'kikiitick:alerta {mensaje : Qué falló}';

    protected $description = 'Envía una alerta operativa a los administradores (como mucho una cada 6 horas por mensaje).';

    private const HORAS_SIN_REPETIR = 6;

    public function handle(AuditoriaService $auditoria): int
    {
        $mensaje = mb_substr(trim((string) $this->argument('mensaje')), 0, 500);
        if (! Cache::add('alerta-operativa:'.hash('sha256', $mensaje), true, now()->addHours(self::HORAS_SIN_REPETIR))) {
            $this->info('Alerta ya enviada hace poco.');

            return self::SUCCESS;
        }

        $auditoria->registrar('AUDITORIA_SEGURIDAD_OPERACION', 'Alerta operativa', ['detalle' => $mensaje], 'CRIT');
        Notification::send(User::where('rol', 'admin')->get(), new AvisoDePago('alerta_operativa', 'Alerta de operación de KikiiTick', $mensaje, '/'));
        $this->info('Alerta enviada.');

        return self::SUCCESS;
    }
}
