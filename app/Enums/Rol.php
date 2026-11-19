<?php

declare(strict_types=1);

namespace App\Enums;

/** Roles persistidos en `usuarios.rol`. `acceso` = personal de puerta (R-02). */
enum Rol: string
{
    case Admin = 'admin';
    case Organizador = 'organizador';
    case Cliente = 'cliente';
    case Vendedor = 'vendedor';
    case Acceso = 'acceso';

    /** @return array<int,string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }

    /** Vende en taquilla (POS): el cajero, el organizador dueño y el admin. */
    public function puedeVenderEnTaquilla(): bool
    {
        return in_array($this, [self::Vendedor, self::Organizador, self::Admin], true);
    }

    /** Valida boletos en puerta: personal de acceso, organizador dueño y admin. */
    public function puedeValidarAccesos(): bool
    {
        return in_array($this, [self::Acceso, self::Organizador, self::Admin], true);
    }
}
