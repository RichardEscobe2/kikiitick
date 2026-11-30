<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Notifications\IntentosDeAccesoNotification;
use Illuminate\Support\Facades\Cache;

/**
 * Freno por CUENTA (además del freno por IP): tras varios fallos seguidos contra un mismo correo, ese correo espera, cada
 * vez más, aunque los intentos vengan de direcciones distintas. La espera es corta y se levanta al restablecer la
 * contraseña, para que no sirva para dejar fuera a su dueño. Cuenta igual exista o no la cuenta (no revela nada).
 */
class BloqueoCuentaService
{
    public const FALLOS_PERMITIDOS = 5;

    /** Segundos de espera en el primer, segundo y siguientes bloqueos dentro de la hora. */
    public const ESPERAS = [60, 300, 900];

    private const VENTANA = 900;

    private const MEMORIA = 3600;

    /** Segundos que faltan para poder intentarlo; 0 si no está bloqueada. */
    public function espera(string $correo): int
    {
        return max(0, (int) Cache::get($this->clave($correo, 'hasta'), 0) - now()->getTimestamp());
    }

    public function fallo(string $correo, ?User $usuario): void
    {
        $fallos = $this->clave($correo, 'fallos');
        Cache::add($fallos, 0, self::VENTANA);
        if (Cache::increment($fallos) < self::FALLOS_PERMITIDOS) {
            return;
        }

        $niveles = $this->clave($correo, 'nivel');
        Cache::add($niveles, 0, self::MEMORIA);
        $nivel = (int) Cache::increment($niveles);
        $segundos = self::ESPERAS[min($nivel, count(self::ESPERAS)) - 1];

        Cache::put($this->clave($correo, 'hasta'), now()->getTimestamp() + $segundos, $segundos);
        // Cumplida la espera, un solo fallo más vuelve a bloquear.
        Cache::put($fallos, self::FALLOS_PERMITIDOS - 1, self::VENTANA);

        app(AuditoriaService::class)->registrar('AUDITORIA_SEGURIDAD_BLOQUEO', 'Cuenta en espera por intentos fallidos', [
            'usuario_id' => $usuario?->id, 'espera_segundos' => $segundos, 'ip' => request()->ip(),
        ], 'WARN');

        if ($usuario && Cache::add($this->clave($correo, 'aviso'), true, self::MEMORIA)) {
            $usuario->notify(new IntentosDeAccesoNotification);
        }
    }

    public function limpiar(string $correo): void
    {
        foreach (['fallos', 'hasta', 'nivel'] as $parte) {
            Cache::forget($this->clave($correo, $parte));
        }
    }

    private function clave(string $correo, string $parte): string
    {
        return 'acceso:'.hash('sha256', mb_strtolower(trim($correo))).':'.$parte;
    }
}
