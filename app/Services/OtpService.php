<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Códigos de seguridad de 6 dígitos para acciones sensibles (10 min, 5 intentos, un solo uso, guardados como hash).
 * Se envían por Telegram si el usuario lo verificó, o por correo. `KIKITICK_OTP`: `auto` (se exigen solo si hay un
 * canal que entregue de verdad), `obligatorio` o `desactivado`.
 */
class OtpService
{
    private const MINUTOS = 10;

    private const INTENTOS = 5;

    public function __construct(private readonly TelegramService $telegram) {}

    public function canal(User $u): ?string
    {
        if ($u->telegram_chat_id && $this->telegram->configurado()) {
            return 'telegram';
        }

        return in_array(config('mail.default'), ['log', 'array', null], true) ? null : 'correo';
    }

    public function exigido(User $u): bool
    {
        return match (config('kikitick.otp')) {
            'obligatorio' => true,
            'desactivado' => false,
            default => $this->canal($u) !== null,
        };
    }

    /** @return string canal usado */
    public function enviar(User $u, string $proposito): string
    {
        $codigo = (string) random_int(100000, 999999);
        Cache::put($this->clave($u, $proposito), ['hash' => Hash::make($codigo), 'intentos' => 0, 'expira' => now()->addMinutes(self::MINUTOS)->timestamp], now()->addMinutes(self::MINUTOS));

        $canal = $this->canal($u) ?? 'correo';
        if ($canal === 'telegram') {
            $this->telegram->enviar((string) $u->telegram_chat_id, "KikiiTick: tu código de seguridad es {$codigo}. Vence en ".self::MINUTOS.' minutos. No lo compartas.');
        } else {
            Mail::to($u->correo)->send(new CodigoVerificacionMail($codigo));
        }

        return $canal;
    }

    /** @throws ValidationException con el campo `codigo` */
    public function exigir(User $u, string $proposito, ?string $codigo): void
    {
        if (! $this->exigido($u)) {
            return;
        }

        $clave = $this->clave($u, $proposito);
        $dato = Cache::get($clave);
        $error = null;
        if (! $codigo) {
            $error = 'Escribe el código de seguridad que te enviamos.';
        } elseif (! $dato || $dato['expira'] < now()->timestamp) {
            $error = 'El código venció o no se ha solicitado. Pide uno nuevo.';
        } elseif (! Hash::check($codigo, $dato['hash'])) {
            $dato['intentos']++;
            $dato['intentos'] >= self::INTENTOS ? Cache::forget($clave) : Cache::put($clave, $dato, now()->addSeconds(max(1, $dato['expira'] - now()->timestamp)));
            $error = 'El código no es correcto.';
        }

        if ($error) {
            throw ValidationException::withMessages(['codigo' => $error]);
        }

        Cache::forget($clave);
    }

    private function clave(User $u, string $proposito): string
    {
        return "otp:{$proposito}:{$u->id}";
    }
}
