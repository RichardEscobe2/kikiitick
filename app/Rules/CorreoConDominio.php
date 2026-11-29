<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\VerificadorDominioCorreo;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

/**
 * Correo completo de ALTA de cuenta: formato RFC estricto y dominio con TLD alfabético de 2+ letras
 * (`arturo@gmail` y `a@localhost` se rechazan). No consulta DNS: la propiedad del buzón la prueba el OTP (RN-24).
 * Se usa solo al crear cuentas; iniciar sesión o recuperar no endurecen para no bloquear cuentas existentes.
 * La misma definición vive en el cliente: `PATRON_CORREO` (useSaneoFormulario.js).
 */
class CorreoConDominio implements ValidationRule
{
    public const PATRON = '/^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/';

    public const MENSAJE = 'Ingresa un correo completo, por ejemplo nombre@dominio.com.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $correo = is_string($value) ? trim($value) : '';

        $formatoValido = $correo !== ''
            && preg_match(self::PATRON, $correo) === 1
            && ! Validator::make(['c' => $correo], ['c' => 'email:rfc,strict'])->fails();

        if (! $formatoValido) {
            $fail(self::MENSAJE);

            return;
        }

        // Antes de cualquier envío: el dominio debe tener servidor de correo.
        if (config('kikitick.verificar_mx') && ! app(VerificadorDominioCorreo::class)->recibeCorreo($correo)) {
            $fail('El dominio «'.substr((string) strrchr($correo, '@'), 1).'» no existe o no recibe correo. Revisa la dirección.');
        }
    }
}
