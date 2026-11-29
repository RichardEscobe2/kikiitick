<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Códigos de la CUENTA (activar el registro y recuperar la contraseña). En la base solo se guarda su hash.
 *
 * - Un código sirve para un solo propósito, vence a los 10 minutos y se usa una sola vez.
 * - Cada comprobación consume un intento ANTES de comparar, con un UPDATE condicional: peticiones simultáneas no pueden
 *   probar más de 5 veces. Al quinto fallo el código se destruye.
 * - Entre envíos pasan 60 s y hay un tope por hora. Ambos se cuentan por correo, exista o no la cuenta, para no delatarla.
 *
 * Las acciones con sesión iniciada (contraseña y expediente) usan `OtpService`.
 */
class CodigoCuentaService
{
    public const ACTIVACION = 'activacion';

    public const RECUPERACION = 'recuperacion';

    public const MINUTOS = 10;

    public const INTENTOS = 5;

    public const ESPERA_REENVIO = 60;

    public const ENVIOS_POR_HORA = 5;

    public const MENSAJE_INVALIDO = 'El código no es correcto o venció. Solicita uno nuevo.';

    public const MENSAJE_AGOTADO = 'Demasiados intentos. Ese código ya no sirve: solicita uno nuevo.';

    /**
     * Reserva el turno de envío para un correo. Devuelve null si puede enviarse o el mensaje y los segundos de espera.
     *
     * @return array{message: string, reenviar_en: int}|null
     */
    public function reservarEnvio(string $correo, string $proposito): ?array
    {
        $clave = $this->clave($correo, $proposito);
        $hasta = now()->addSeconds(self::ESPERA_REENVIO)->timestamp;

        if (! Cache::add("{$clave}:espera", $hasta, self::ESPERA_REENVIO)) {
            $segundos = max(1, (int) Cache::get("{$clave}:espera") - now()->timestamp);

            return ['message' => "Ya te enviamos un código. Espera {$segundos} segundos para pedir otro.", 'reenviar_en' => $segundos];
        }

        Cache::add("{$clave}:hora", 0, 3600);
        if ((int) Cache::increment("{$clave}:hora") > self::ENVIOS_POR_HORA) {
            Cache::forget("{$clave}:espera");

            return ['message' => 'Pediste demasiados códigos. Inténtalo de nuevo en una hora.', 'reenviar_en' => 3600];
        }

        return null;
    }

    /** Si el correo no salió, se puede volver a pedir sin esperar. */
    public function liberarEnvio(string $correo, string $proposito): void
    {
        Cache::forget($this->clave($correo, $proposito).':espera');
    }

    /** Genera un código nuevo (el anterior deja de servir) y devuelve el texto SOLO para enviarlo por correo. */
    public function emitir(User $usuario, string $proposito): string
    {
        $codigo = (string) random_int(100000, 999999);

        $usuario->forceFill([
            'codigo_verificacion' => Hash::make($codigo),
            'codigo_proposito' => $proposito,
            'codigo_intentos' => 0,
            'codigo_expira_en' => now()->addMinutes(self::MINUTOS),
        ])->save();

        return $codigo;
    }

    /** Comprueba y consume el código. Devuelve null si es correcto, o el mensaje de rechazo. */
    public function consumir(?User $usuario, string $proposito, string $codigo): ?string
    {
        if (! $usuario) {
            return self::MENSAJE_INVALIDO;
        }

        $vigente = fn () => User::query()->whereKey($usuario->getKey())->where('codigo_proposito', $proposito)->whereNotNull('codigo_verificacion');

        $consumido = $vigente()->where('codigo_expira_en', '>', now())->where('codigo_intentos', '<', self::INTENTOS)->increment('codigo_intentos');
        if ($consumido !== 1) {
            return self::MENSAJE_INVALIDO;
        }

        $actual = $vigente()->first();
        if (! $actual) {
            return self::MENSAJE_INVALIDO;
        }

        $hash = (string) $actual->codigo_verificacion;
        $anulado = ['codigo_verificacion' => null, 'codigo_proposito' => null, 'codigo_intentos' => 0, 'codigo_expira_en' => null];

        if (password_get_info($hash)['algo'] !== null && Hash::check($codigo, $hash)) {
            // Un solo uso: solo una de dos peticiones simultáneas logra anularlo.
            return $vigente()->where('codigo_verificacion', $hash)->update($anulado) === 1 ? null : self::MENSAJE_INVALIDO;
        }

        if ((int) $actual->codigo_intentos >= self::INTENTOS) {
            $vigente()->where('codigo_verificacion', $hash)->update($anulado);

            return self::MENSAJE_AGOTADO;
        }

        return self::MENSAJE_INVALIDO;
    }

    private function clave(string $correo, string $proposito): string
    {
        return "codigo-cuenta:{$proposito}:".hash('sha256', mb_strtolower(trim($correo)));
    }
}
