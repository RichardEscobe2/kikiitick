<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\CodigoSeguridadException;
use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Códigos de seguridad de 6 dígitos para acciones sensibles (10 min, 5 intentos, un solo uso, guardados como hash).
 * Se envían por correo y, si el usuario verificó su teléfono, también por Telegram. Nunca viajan en la respuesta del API.
 *
 * Cambiar la contraseña lo exige SIEMPRE. Para el resto manda `KIKITICK_OTP`: `auto` (se exige solo si hay un canal que
 * entregue de verdad), `obligatorio` o `desactivado`.
 */
class OtpService
{
    public const MINUTOS = 10;

    public const ESPERA_REENVIO = 60;

    private const INTENTOS = 5;

    private const SIEMPRE = ['contrasena', 'sesion'];

    public function __construct(private readonly TelegramBotService $telegram) {}

    /** Telegram solo cuenta como canal mientras el teléfono sigue verificado. */
    private function porTelegram(User $u): bool
    {
        return $u->telegram_chat_id && $u->telefono_verificado_at && $this->telegram->configurado();
    }

    public function canal(User $u): ?string
    {
        if ($this->porTelegram($u)) {
            return 'telegram';
        }

        return in_array(config('mail.default'), ['log', 'array', null], true) ? null : 'correo';
    }

    /** En producción un mailer `log` escribiría el código en el registro del servidor: ahí no cuenta como entrega. */
    public function correoDisponible(): bool
    {
        return ! app()->isProduction() || ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    public function puedeEntregar(User $u): bool
    {
        return $this->correoDisponible() || $this->porTelegram($u);
    }

    public function exigido(User $u, ?string $proposito = null): bool
    {
        if (in_array($proposito, self::SIEMPRE, true)) {
            return true;
        }

        return match (config('kikitick.otp')) {
            'obligatorio' => true,
            'desactivado' => false,
            default => $this->canal($u) !== null,
        };
    }

    /**
     * @return list<string> canales por los que sí salió el código
     *
     * @throws CodigoSeguridadException
     */
    public function enviar(User $u, string $proposito): array
    {
        if (! $this->puedeEntregar($u)) {
            throw new CodigoSeguridadException('El envío de códigos todavía no está configurado. Contacta a soporte.', 503, 'otp_sin_canal');
        }
        $espera = $this->clave($u, $proposito).':espera';
        if (! Cache::add($espera, now()->addSeconds(self::ESPERA_REENVIO)->timestamp, self::ESPERA_REENVIO)) {
            $segundos = max(1, (int) Cache::get($espera) - now()->timestamp);
            throw new CodigoSeguridadException("Ya te enviamos un código. Espera {$segundos} segundos para pedir otro.", 429, 'otp_en_espera', $segundos);
        }

        $codigo = (string) random_int(100000, 999999);
        Cache::put($this->clave($u, $proposito), ['hash' => Hash::make($codigo), 'intentos' => 0, 'expira' => now()->addMinutes(self::MINUTOS)->timestamp], now()->addMinutes(self::MINUTOS));

        $canales = [];
        if ($this->correoDisponible()) {
            try {
                Mail::to($u->correo)->queue(new CodigoVerificacionMail($codigo, $proposito));
                $canales[] = 'correo';
            } catch (\Throwable $e) {
                // Solo la clase: el mensaje del transporte puede incluir credenciales o el cuerpo del correo.
                Log::warning('No se pudo enviar el código por correo.', ['usuario_id' => $u->id, 'error' => $e::class]);
            }
        }
        if ($this->porTelegram($u)
            && $this->telegram->enviar((string) $u->telegram_chat_id, "KikiiTick: tu código de seguridad es {$codigo}. Vence en ".self::MINUTOS.' minutos. No lo compartas.')) {
            $canales[] = 'telegram';
        }

        if ($canales === []) {
            Cache::forget($this->clave($u, $proposito));
            Cache::forget($espera);
            throw new CodigoSeguridadException('No pudimos enviarte el código. Inténtalo de nuevo en unos minutos.', 503, 'otp_no_enviado');
        }

        return $canales;
    }

    /** Permite pedir un código nuevo de inmediato (p. ej. tras usar el del inicio de sesión). */
    public function liberarEspera(User $u, string $proposito): void
    {
        Cache::forget($this->clave($u, $proposito).':espera');
    }

    /** @throws ValidationException con el campo `codigo` */
    public function exigir(User $u, string $proposito, ?string $codigo): void
    {
        if (! $this->exigido($u, $proposito)) {
            return;
        }

        $clave = $this->clave($u, $proposito);

        // Una comprobación a la vez por código: peticiones simultáneas no pueden superar el tope de intentos.
        Cache::lock("{$clave}:candado", 10)->block(5, fn () => $this->comprobar($clave, $codigo));
    }

    private function comprobar(string $clave, ?string $codigo): void
    {
        $dato = Cache::get($clave);
        $error = null;
        if (! $codigo) {
            $error = 'Escribe el código de seguridad que te enviamos.';
        } elseif (! $dato || $dato['expira'] < now()->timestamp) {
            $error = 'El código venció o no se ha solicitado. Pide uno nuevo.';
        } elseif (! Hash::check($codigo, $dato['hash'])) {
            $dato['intentos']++;
            if ($dato['intentos'] >= self::INTENTOS) {
                Cache::forget($clave);
                $error = 'Demasiados intentos. Pide un código nuevo.';
            } else {
                Cache::put($clave, $dato, now()->addSeconds(max(1, $dato['expira'] - now()->timestamp)));
                $error = 'El código no es correcto.';
            }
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
