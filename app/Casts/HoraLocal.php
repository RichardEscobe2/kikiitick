<?php

namespace App\Casts;

use App\Support\Negocio;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Columna con hora de pared del recinto: se guardan los dígitos locales y se lee como un instante en la zona del negocio.
 *
 * @implements CastsAttributes<Carbon, Carbon|string>
 */
class HoraLocal implements CastsAttributes, SerializesCastableAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, Negocio::zona());
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');   // los dígitos ya son la hora de pared
        }
        $fecha = Carbon::parse($value, Negocio::zona());
        // Un texto con desfase explícito («…Z», «-06:00») es un instante: se pasa a la hora del recinto.
        if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', trim((string) $value))) {
            $fecha->setTimezone(Negocio::zona());
        }

        return $fecha->format('Y-m-d H:i:s');
    }

    /** El JSON lleva el desfase («2026-12-05T20:00:00-06:00»). */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->get($model, $key, $attributes[$key] ?? null, $attributes)?->toIso8601String();
    }
}
