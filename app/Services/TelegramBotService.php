<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TelefonoVerificacion;
use App\Models\User;
use App\Support\FrontendUrl;
use App\Support\Telefono;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bot de Telegram: envío de mensajes y verificación del teléfono. El token del bot nunca se registra.
 *
 * Verificación: la persona pide un enlace desde su perfil, abre el bot (`/start <token>`, o `/verificar <código>`) y
 * comparte SU contacto. Solo el contacto propio (`contact.user_id === from.id`, que certifica Telegram) cuyo número
 * coincide con el capturado marca el teléfono como verificado. El enlace y el código únicamente asocian la conversación.
 */
class TelegramBotService
{
    public const MINUTOS = 10;

    public const ESPERA_REENVIO = 60;

    public const INTENTOS = 5;

    public function __construct(private readonly AuditoriaService $auditoria) {}

    // ───────── Cliente del bot ─────────

    public function configurado(): bool
    {
        return trim((string) config('services.telegram.bot_token')) !== '' && trim((string) config('services.telegram.bot_username')) !== '';
    }

    public function usuarioDelBot(): string
    {
        return ltrim((string) config('services.telegram.bot_username'), '@');
    }

    public function enlace(string $token): string
    {
        return 'https://t.me/'.$this->usuarioDelBot().'?start='.$token;
    }

    /** @param  array<string,mixed>  $extra */
    public function enviar(string $chatId, string $texto, array $extra = []): bool
    {
        return $this->llamar('sendMessage', ['chat_id' => $chatId, 'text' => $texto] + $extra) !== null;
    }

    /**
     * @param  array<string,mixed>  $datos
     * @return array<mixed>|null respuesta de Telegram si la aceptó; null si no se pudo
     */
    public function llamar(string $metodo, array $datos = []): ?array
    {
        if (! $this->configurado()) {
            return null;
        }

        try {
            $url = 'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$metodo;
            // Los métodos sin parámetros (getMe, getWebhookInfo) se piden con GET.
            $r = $datos === [] ? Http::timeout(8)->get($url) : Http::timeout(8)->asJson()->post($url, $datos);
            if (! $r->successful()) {
                Log::warning('Telegram rechazó la petición.', ['metodo' => $metodo, 'estado' => $r->status()]);

                return null;
            }

            return (array) $r->json();
        } catch (\Throwable $e) {
            // Solo la clase: el mensaje incluiría la URL con el token.
            Log::warning('No se pudo contactar a Telegram.', ['metodo' => $metodo, 'error' => $e::class]);

            return null;
        }
    }

    // ───────── Solicitud desde el perfil ─────────

    /** @return array{deep_link:string, codigo_manual:string, expires_in:int, reenviar_en:int, telefono:string, bot:string} */
    public function iniciar(User $usuario, string $telefono): array
    {
        if ($this->numeroOcupado($telefono, $usuario->id)) {
            throw ValidationException::withMessages(['telefono' => 'Ese número ya está verificado en otra cuenta.']);
        }

        $token = Str::random(32);
        $codigo = DB::transaction(function () use ($usuario, $telefono, $token) {
            // Una solicitud nueva deja sin efecto las anteriores de la misma persona.
            TelefonoVerificacion::where('usuario_id', $usuario->id)->delete();
            do {
                $codigo = (string) random_int(100000, 999999);
            } while (TelefonoVerificacion::vigentes()->where('codigo_otp_hash', $this->huellaDeCodigo($codigo))->exists());

            TelefonoVerificacion::create([
                'usuario_id' => $usuario->id,
                'telefono_pendiente' => $telefono,
                'token_hash' => hash('sha256', $token),
                'codigo_otp_hash' => $this->huellaDeCodigo($codigo),
                'expires_at' => now()->addMinutes(self::MINUTOS),
            ]);

            return $codigo;
        });

        return [
            'deep_link' => $this->enlace($token), 'codigo_manual' => $codigo, 'expires_in' => self::MINUTOS * 60,
            'reenviar_en' => self::ESPERA_REENVIO, 'telefono' => $telefono, 'bot' => $this->usuarioDelBot(),
        ];
    }

    public function desvincular(User $usuario): void
    {
        TelefonoVerificacion::where('usuario_id', $usuario->id)->delete();
        $usuario->forceFill(['telefono_verificado_at' => null, 'telegram_chat_id' => null, 'telegram_username' => null])->save();
        $this->auditoria->registrar('AUDITORIA_PERFIL', 'Telegram desvinculado', [], 'INFO', $usuario, 'usuario', $usuario->id);
    }

    // ───────── Mensajes que llegan al bot ─────────

    /** @param  array<string,mixed>  $mensaje  campo `message` de la actualización de Telegram */
    public function atender(array $mensaje): void
    {
        $chat = (string) data_get($mensaje, 'chat.id', '');
        // Solo conversaciones privadas: en un grupo cualquiera podría leer los mensajes.
        if ($chat === '' || data_get($mensaje, 'chat.type') !== 'private') {
            return;
        }

        $texto = trim((string) data_get($mensaje, 'text', ''));
        if (is_array($contacto = data_get($mensaje, 'contact'))) {
            $this->recibirContacto($chat, $contacto, $mensaje);
        } elseif (preg_match('#^/start(?:@\w+)? ([A-Za-z0-9]{32})$#', $texto, $m)) {
            $this->asociar($chat, TelefonoVerificacion::vigentes()->where('token_hash', hash('sha256', $m[1]))->first());
        } elseif (preg_match('#^/verificar(?:@\w+)? (\d{6})$#', $texto, $m)) {
            $this->asociarPorCodigo($chat, $m[1]);
        } else {
            $this->enviar($chat, 'Hola, soy el bot de KikiiTick. Para verificar tu teléfono entra a «Mi perfil» en KikiiTick y toca «Verificar por Telegram».');
        }
    }

    private function asociarPorCodigo(string $chat, string $codigo): void
    {
        // Tope de pruebas por conversación: el código no se puede adivinar a fuerza bruta.
        $clave = "tg:codigos:{$chat}";
        Cache::add($clave, 0, self::MINUTOS * 60);
        if ((int) Cache::increment($clave) > self::INTENTOS) {
            $this->enviar($chat, 'Demasiados intentos. Espera unos minutos y genera un enlace nuevo desde tu perfil.');

            return;
        }

        $this->asociar($chat, TelefonoVerificacion::vigentes()->where('codigo_otp_hash', $this->huellaDeCodigo($codigo))->first());
    }

    /** Paso A: asocia provisionalmente la conversación y pide el contacto con el botón nativo. */
    private function asociar(string $chat, ?TelefonoVerificacion $solicitud): void
    {
        $usuario = $solicitud?->usuario;
        if (! $solicitud || ! $usuario) {
            $this->enviar($chat, 'Ese enlace o código venció o no existe. Genera uno nuevo desde «Mi perfil» en KikiiTick.');

            return;
        }

        DB::transaction(function () use ($chat, $solicitud) {
            TelefonoVerificacion::where('chat_id', $chat)->whereKeyNot($solicitud->id)->update(['chat_id' => null]);
            $solicitud->update(['chat_id' => $chat]);
        });

        // Se dice de quién es la cuenta: si el enlace lo mandó otra persona, quien lo abre puede darse cuenta.
        $this->enviar($chat, "Toca el botón de abajo para confirmar tu número de teléfono en KikiiTick.\n\n"
            .'Cuenta: '.$this->correoEnmascarado((string) $usuario->correo)
            ."\nSi no fuiste tú quien lo pidió, no compartas tu número.", $this->tecladoDeContacto());
    }

    /**
     * Paso B: el contacto compartido.
     *
     * @param  array<string,mixed>  $contacto
     * @param  array<string,mixed>  $mensaje
     */
    private function recibirContacto(string $chat, array $contacto, array $mensaje): void
    {
        $resultado = DB::transaction(function () use ($chat, $contacto, $mensaje) {
            $solicitud = TelefonoVerificacion::vigentes()->where('chat_id', $chat)->lockForUpdate()->latest('id')->first();
            $usuario = $solicitud?->usuario;
            if (! $solicitud || ! $usuario) {
                return ['sin_solicitud'];
            }
            // Telegram solo pone en `contact.user_id` al dueño del número: un contacto reenviado no sirve.
            if (! isset($contacto['user_id']) || (string) $contacto['user_id'] !== (string) data_get($mensaje, 'from.id')) {
                return $this->fallar($solicitud, 'ajeno');
            }
            if (Telefono::deContacto((string) ($contacto['phone_number'] ?? '')) !== $solicitud->telefono_pendiente) {
                return $this->fallar($solicitud, 'distinto');
            }
            if ($this->numeroOcupado($solicitud->telefono_pendiente, $usuario->id)) {
                $solicitud->delete();

                return ['ocupado'];
            }

            $solicitud->update(['verified_at' => now()]);
            // Una conversación de Telegram queda ligada a una sola cuenta.
            User::where('telegram_chat_id', $chat)->whereKeyNot($usuario->id)->update(['telegram_chat_id' => null, 'telegram_username' => null]);
            $usuario->forceFill([
                'telefono' => $solicitud->telefono_pendiente,
                'telefono_verificado_at' => now(),
                'telegram_chat_id' => $chat,
                'telegram_username' => Str::limit((string) data_get($mensaje, 'from.username'), 64, '') ?: null,
            ])->save();
            $this->auditoria->registrar('AUDITORIA_PERFIL', 'Teléfono verificado', ['modo' => 'telegram'], 'INFO', $usuario, 'usuario', $usuario->id);

            return ['verificado'];
        });

        match ($resultado[0]) {
            'verificado' => $this->enviar($chat, '✅ Tu teléfono quedó verificado en KikiiTick.', $this->sinTeclado()),
            'ajeno' => $this->enviar($chat, "Ese contacto no es el tuyo. Usa el botón «Compartir mi número» para enviar el número de esta cuenta de Telegram.{$resultado[1]}", $resultado[2] ? $this->tecladoDeContacto() : $this->sinTeclado()),
            'distinto' => $this->enviar($chat, "El número de tu Telegram no coincide con el que escribiste en KikiiTick ({$resultado[3]}).\n\n"
                .'Si lo escribiste mal, corrígelo en tu perfil y genera un enlace nuevo: '.FrontendUrl::base()."/perfil/datos{$resultado[1]}", $resultado[2] ? $this->tecladoDeContacto() : $this->sinTeclado()),
            'ocupado' => $this->enviar($chat, 'Ese número ya está verificado en otra cuenta de KikiiTick.', $this->sinTeclado()),
            default => $this->enviar($chat, 'No hay ninguna verificación pendiente o ya venció. Genera un enlace nuevo desde «Mi perfil» en KikiiTick.', $this->sinTeclado()),
        };
    }

    /** @return array{0:string, 1:string, 2:bool, 3:string} motivo, texto sobre los intentos, si puede reintentar y número esperado */
    private function fallar(TelefonoVerificacion $solicitud, string $motivo): array
    {
        $solicitud->increment('intentos');
        $quedan = self::INTENTOS - $solicitud->intentos;

        return [
            $motivo,
            $quedan > 0 ? "\n\nTe quedan {$quedan} intentos." : "\n\nSe agotaron los intentos: genera un enlace nuevo desde tu perfil.",
            $quedan > 0,
            Telefono::enmascarar($solicitud->telefono_pendiente),
        ];
    }

    private function numeroOcupado(string $telefono, int $excepto): bool
    {
        return User::where('telefono_hash', Telefono::huella($telefono))->whereNotNull('telefono_verificado_at')->whereKeyNot($excepto)->exists();
    }

    private function huellaDeCodigo(string $codigo): string
    {
        return hash_hmac('sha256', $codigo, (string) config('app.key'));
    }

    private function correoEnmascarado(string $correo): string
    {
        [$local, $dominio] = array_pad(explode('@', $correo, 2), 2, '');

        return mb_substr($local, 0, 3).'•••@'.$dominio;
    }

    /** @return array<string,mixed> */
    private function tecladoDeContacto(): array
    {
        return ['reply_markup' => [
            'keyboard' => [[['text' => 'Compartir mi número', 'request_contact' => true]]],
            'one_time_keyboard' => true, 'resize_keyboard' => true,
        ]];
    }

    /** @return array<string,mixed> */
    private function sinTeclado(): array
    {
        return ['reply_markup' => ['remove_keyboard' => true]];
    }
}
