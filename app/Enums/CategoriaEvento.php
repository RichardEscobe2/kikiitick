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
    case StandUp = 'StandUp';
    case Festival = 'Festival';
    case Infantil = 'Infantil';
    case Otro = 'Otro';

    /** Texto para mostrar (el valor persistido de «Stand Up» es `StandUp`, el que ya envía el wizard). */
    public function etiqueta(): string
    {
        return $this === self::StandUp ? 'Stand Up' : $this->value;
    }

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
