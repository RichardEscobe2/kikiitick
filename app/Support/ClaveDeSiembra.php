<?php

namespace App\Support;

use App\Rules\ReglasContrasena;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Contraseñas de las cuentas que crean los sembradores. Nunca hay un valor escrito en el código:
 *
 *  - producción: una variable `KIKITICK_CLAVE_<CUENTA>` por cuenta, todas distintas;
 *  - otros entornos: esa variable o la común `KIKITICK_CLAVE_INICIAL`;
 *  - pruebas (`APP_ENV=testing`) sin variables: una contraseña aleatoria que vive lo que dura el proceso.
 */
class ClaveDeSiembra
{
    public const MINIMO = 16;

    private static ?string $deLaPrueba = null;

    /** Nombre corto de la cuenta: lo que va tras el «+» del correo (`admin`, `taquilla2`…). */
    public static function alias(string $correo): string
    {
        return Str::lower(Str::before(Str::after($correo, '+'), '@'));
    }

    /**
     * Resuelve y valida todas a la vez, para fallar antes de tocar la base.
     *
     * @param  list<string>  $correos
     * @return array<string,string> correo => contraseña
     */
    public static function paraCuentas(array $correos): array
    {
        $claves = [];
        foreach ($correos as $correo) {
            $claves[$correo] = self::para(self::alias($correo));
        }
        if (app()->isProduction() && count(array_unique($claves)) !== count($claves)) {
            throw new RuntimeException('En producción cada cuenta necesita una contraseña distinta.');
        }

        return $claves;
    }

    public static function para(string $alias): string
    {
        $variable = 'KIKITICK_CLAVE_'.Str::upper($alias);
        $clave = (string) config("kikitick.siembra.claves.{$alias}");
        if ($clave === '' && ! app()->isProduction()) {
            $clave = (string) config('kikitick.siembra.clave_inicial');
        }
        if ($clave === '' && app()->runningUnitTests()) {
            return self::$deLaPrueba ??= Str::password(24);
        }
        if ($clave === '') {
            throw new RuntimeException("Falta la contraseña de la cuenta «{$alias}»: define {$variable}".(app()->isProduction() ? '' : ' o KIKITICK_CLAVE_INICIAL').' en el entorno.');
        }
        self::exigirFuerte($clave, $variable);

        return $clave;
    }

    public static function exigirFuerte(string $clave, string $origen): void
    {
        $falla = Validator::make(['clave' => $clave], ['clave' => ['string', 'min:'.self::MINIMO, 'max:128', ...ReglasContrasena::reglas()]])->fails();
        if ($falla) {
            // El mensaje nunca incluye el valor.
            throw new RuntimeException("{$origen} no cumple la política: al menos ".self::MINIMO.' caracteres, con mayúscula, minúscula, número y símbolo.');
        }
    }
}
