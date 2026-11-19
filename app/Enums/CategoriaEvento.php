<?php

declare(strict_types=1);

namespace App\Enums;

/** Catálogo de `eventos.categoria` (la columna sigue siendo string para no romper datos previos). */
enum CategoriaEvento: string
{
    case Concierto = 'Concierto';
    case Teatro = 'Teatro';
    case Conferencia = 'Conferencia';
    case Deportes = 'Deportes';
    case StandUp = 'Stand Up';
    case Festival = 'Festival';
    case Infantil = 'Infantil';
    case Otro = 'Otro';

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
