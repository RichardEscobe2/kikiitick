<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Reloj del negocio. Los instantes se guardan en UTC; los «días» (cortes, indicadores, vigencias) son los de la zona del
 * negocio. Nada fuera de aquí debe usar `today()` para decidir qué día es.
 */
final class Negocio
{
    public static function zona(): string
    {
        return (string) config('kikitick.zona_horaria');
    }

    public static function ahora(): Carbon
    {
        return Carbon::now(self::zona());
    }

    /** La fecha de hoy en el negocio, como medianoche en la zona de la app (comparable con columnas `date`). */
    public static function hoy(): Carbon
    {
        return Carbon::parse(self::ahora()->toDateString());
    }

    /** Instante (UTC) en que empieza un día del negocio. */
    public static function inicioDelDia(string $fecha): Carbon
    {
        return Carbon::parse(substr($fecha, 0, 10), self::zona())->startOfDay()->setTimezone(config('app.timezone'));
    }

    /** Instante (UTC) en que termina un día del negocio. */
    public static function finDelDia(string $fecha): Carbon
    {
        return Carbon::parse(substr($fecha, 0, 10), self::zona())->endOfDay()->setTimezone(config('app.timezone'));
    }

    /** Un instante guardado en UTC, visto con el reloj del negocio. */
    public static function local(CarbonInterface|string $instanteUtc): Carbon
    {
        return Carbon::parse($instanteUtc, config('app.timezone'))->setTimezone(self::zona());
    }

    /** Una hora de pared (como `eventos.fecha_hora`) en ISO 8601 con su desfase: el navegador no puede malinterpretarla. */
    public static function isoDePared(?string $pared): ?string
    {
        return $pared === null || $pared === '' ? null : Carbon::parse($pared, self::zona())->toIso8601String();
    }
}
