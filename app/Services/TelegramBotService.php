<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TelefonoVerificacion;
use App\Models\User;
use App\Support\FrontendUrl;
use App\Support\Telefono;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bot de Telegram: envío de mensajes y verificación del teléfono. El token del bot nunca se registra.
 *
 * Verificación en dos pruebas:
 *  1. De quién es el número: la persona comparte SU contacto (`contact.user_id === from.id`, que certifica Telegram) y debe
 *     coincidir con el capturado. Se pide la primera vez y cada vez que el número cambia respecto al ya demostrado.
 *  2. Quién pide la verificación: el bot envía un código de 6 dígitos a ese chat y se escribe en KikiiTick.
 * Un código sin la primera prueba solo demostraría el control de un chat, no del número.
 */
class TelegramBotService
{
    public const MINUTOS = 10;

    public const ESPERA_REENVIO = 60;

    public const INTENTOS = 5;

    /** Tope de códigos por persona y hora: impide seguir probando indefinidamente con códigos nuevos. */
    public const CODIGOS_POR_HORA = 5;

    /** La solicitud sobrevive al código para poder pedir otro sin volver a empezar. */
    public const MINUTOS_CON_CODIGO = 30;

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

    /**
     * Crea la solicitud. Con un chat ya vinculado se avanza sin enlace: si ese número ya está demostrado se envía el
     * código; si no, se pide el contacto en ese chat. Sin chat (o si no se le puede escribir) queda el enlace.
     *
     * @return array{modo:string, deep_link:string, expires_in:int, reenviar_en:int, telefono:string, bot:string}
     */
    public function iniciar(User $usuario, string $telefono): array
    {
        if ($this->numeroOcupado($telefono, $usuario->id)) {
            throw ValidationException::withMessages(['telefono' => 'Ese número ya está verificado en otra cuenta.']);
        }

        $token = Str::random(32);
        $solicitud = DB::transaction(function () use ($usuario, $telefono, $token) {
            // Una solicitud nueva deja sin efecto las anteriores de la misma persona.
            TelefonoVerificacion::where('usuario_id', $usuario->id)->delete();

            return TelefonoVerificacion::create([
                'usuario_id' => $usuario->id,
                'telefono_pendiente' => $telefono,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes(self::MINUTOS),
            ]);
        });

        $modo = 'abrir';
        if ($chat = $usuario->telegram_chat_id) {
            $solicitud->update(['chat_id' => $chat, 'telegram_username' => $usuario->telegram_username]);
            if ($this->yaDemostrado($usuario, $chat, $telefono)) {
                $solicitud->update(['contacto_confirmado_at' => now()]);
                $modo = $this->enviarCodigo($solicitud) ? 'codigo' : 'abrir';
            } else {
                $modo = $this->pedirContacto($chat, $usuario) ? 'contacto' : 'abrir';
            }
            if ($modo === 'abrir') {
                // El bot ya no puede escribir a ese chat (bloqueado o borrado): se vuelve a empezar con el enlace.
                $solicitud->update(['chat_id' => null, 'contacto_confirmado_at' => null, 'codigo_hash' => null, 'codigo_enviado_at' => null, 'codigo_expira_at' => null]);
            }
        }

        return [
            'modo' => $modo, 'deep_link' => $this->enlace($token), 'expires_in' => self::MINUTOS * 60,
            'reenviar_en' => self::ESPERA_REENVIO, 'telefono' => $telefono, 'bot' => $this->usuarioDelBot(),
        ];
    }

    /**
     * Genera un código nuevo (el anterior deja de servir) y lo envía al chat de la solicitud. En la base solo queda su
     * hash. Devuelve false si no se pudo entregar o se alcanzó el tope por hora.
     */
    public function enviarCodigo(TelefonoVerificacion $solicitud): bool
    {
        $clave = $this->claveDeCodigos($solicitud->usuario_id);
        Cache::add($clave, 0, 3600);
        if ((int) Cache::increment($clave) > self::CODIGOS_POR_HORA) {
            $this->enviar((string) $solicitud->chat_id, 'Pediste demasiados códigos. Inténtalo de nuevo en una hora.', $this->sinTeclado());

            return false;
        }

        $codigo = (string) random_int(100000, 999999);
        $solicitud->update([
            'codigo_hash' => Hash::make($codigo), 'intentos' => 0, 'codigo_enviado_at' => now(),
            'codigo_expira_at' => now()->addMinutes(self::MINUTOS), 'expires_at' => now()->addMinutes(self::MINUTOS_CON_CODIGO),
        ]);

        $entregado = $this->enviar((string) $solicitud->chat_id,
            "🔐 Tu código de verificación de KikiiTick para el número {$solicitud->telefono_pendiente} es: *{$codigo}*. Válido por ".self::MINUTOS.' minutos. No lo compartas con nadie.',
            ['parse_mode' => 'Markdown'] + $this->sinTeclado());
        if (! $entregado) {
            $solicitud->update(['codigo_hash' => null, 'codigo_enviado_at' => null, 'codigo_expira_at' => null]);
        }

        return $entregado;
    }

    public function sinCodigosDisponibles(int $usuarioId): bool
    {
        return (int) Cache::get($this->claveDeCodigos($usuarioId), 0) >= self::CODIGOS_POR_HORA;
    }

    private function claveDeCodigos(int $usuarioId): string
    {
        return "tg:envios:{$usuarioId}";
    }

    /**
     * Comprueba el código escrito en KikiiTick. Cada comprobación consume un intento ANTES de comparar (peticiones
     * simultáneas no superan 5); al quinto fallo el código se destruye.
     */
    public function confirmar(User $usuario, string $codigo): void
    {
        $rechazar = fn (string $motivo) => throw ValidationException::withMessages(['codigo' => $motivo]);

        $solicitud = TelefonoVerificacion::vigentes()->where('usuario_id', $usuario->id)->latest('id')->first();
        if (! $solicitud || ! $solicitud->contacto_confirmado_at) {
            $rechazar('Primero abre el bot y comparte tu número para recibir el código.');
        }
        $vigente = fn () => TelefonoVerificacion::whereKey($solicitud->id)->whereNotNull('codigo_hash');
        $consumido = $vigente()->where('codigo_expira_at', '>', now())->where('intentos', '<', self::INTENTOS)->increment('intentos');
        $actual = $consumido === 1 ? $vigente()->first() : null;
        if (! $actual) {
            $rechazar('El código venció o ya no sirve. Pide uno nuevo.');
        }

        $hash = (string) $actual->codigo_hash;
        if (! Hash::check($codigo, $hash)) {
            if ($actual->intentos >= self::INTENTOS) {
                $vigente()->where('codigo_hash', $hash)->update(['codigo_hash' => null]);
                $rechazar('Demasiados intentos. Ese código ya no sirve: pide uno nuevo.');
            }
            $quedan = self::INTENTOS - $actual->intentos;
            $rechazar('El código no es correcto. '.($quedan === 1 ? 'Te queda 1 intento.' : "Te quedan {$quedan} intentos."));
        }

        DB::transaction(function () use ($usuario, $actual, $hash, $vigente, $rechazar) {
            if ($this->numeroOcupado($actual->telefono_pendiente, $usuario->id)) {
                $rechazar('Ese número ya está verificado en otra cuenta.');
            }
            // Un solo uso: solo una de dos peticiones simultáneas lo anula.
            if ($vigente()->where('codigo_hash', $hash)->update(['codigo_hash' => null, 'verified_at' => now()]) !== 1) {
                $rechazar('El código venció o ya no sirve. Pide uno nuevo.');
            }
            $chat = (string) $actual->chat_id;
            // Una conversación de Telegram queda ligada a una sola cuenta.
            User::where('telegram_chat_id', $chat)->whereKeyNot($usuario->id)
                ->update(['telegram_chat_id' => null, 'telegram_username' => null, 'telegram_telefono_hash' => null]);
            $usuario->forceFill([
                'telefono' => $actual->telefono_pendiente,
                'telefono_verificado_at' => now(),
                'telegram_chat_id' => $chat,
                'telegram_username' => $actual->telegram_username,
                'telegram_telefono_hash' => Telefono::huella($actual->telefono_pendiente),
            ])->save();
            $this->auditoria->registrar('AUDITORIA_PERFIL', 'Teléfono verificado', ['modo' => 'telegram'], 'INFO', $usuario, 'usuario', $usuario->id);
        });

        $this->enviar((string) $usuario->telegram_chat_id, '✅ Número verificado en KikiiTick', $this->sinTeclado());
    }

    public function desvincular(User $usuario): void
    {
        TelefonoVerificacion::where('usuario_id', $usuario->id)->delete();
        $usuario->forceFill(['telefono_verificado_at' => null, 'telegram_chat_id' => null, 'telegram_username' => null, 'telegram_telefono_hash' => null])->save();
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
            $this->asociar($chat, TelefonoVerificacion::vigentes()->where('token_hash', hash('sha256', $m[1]))->first(), $mensaje);
        } else {
            $this->enviar($chat, 'Hola, soy el bot de KikiiTick. Para verificar tu teléfono entra a «Mi perfil» en KikiiTick y toca «Enviar código por Telegram».');
        }
    }

    /**
     * `/start <token>`: asocia la conversación a la solicitud. Si este chat ya demostró ese número, envía el código; si
     * no, pide el contacto con el botón nativo.
     *
     * @param  array<string,mixed>  $mensaje
     */
    private function asociar(string $chat, ?TelefonoVerificacion $solicitud, array $mensaje): void
    {
        $usuario = $solicitud?->usuario;
        if (! $solicitud || ! $usuario) {
            $this->enviar($chat, 'Ese enlace venció o no existe. Genera uno nuevo desde «Mi perfil» en KikiiTick.');

            return;
        }
        // El enlace sirve para una sola conversación: quien lo reciba reenviado no puede quedarse con la solicitud.
        // Excepción: el chat que la web puso por estar ya vinculado (la persona puede haber cambiado de cuenta de
        // Telegram); la conversación nueva empieza de cero y tiene que compartir su contacto.
        if ($solicitud->chat_id !== null && $solicitud->chat_id !== $chat) {
            if ($solicitud->chat_id !== $usuario->telegram_chat_id) {
                $this->enviar($chat, 'Ese enlace ya se abrió en otra conversación. Genera uno nuevo desde tu perfil.');

                return;
            }
            $solicitud->update(['contacto_confirmado_at' => null, 'codigo_hash' => null, 'codigo_enviado_at' => null, 'codigo_expira_at' => null]);
        }
        if ($solicitud->contacto_confirmado_at) {
            $this->enviar($chat, 'Ya te envié el código: escríbelo en KikiiTick. Si no lo ves, pide otro desde tu perfil.');

            return;
        }

        DB::transaction(function () use ($chat, $solicitud, $mensaje) {
            TelefonoVerificacion::where('chat_id', $chat)->whereKeyNot($solicitud->id)->update(['chat_id' => null]);
            $solicitud->update(['chat_id' => $chat, 'telegram_username' => $this->nombreEnTelegram($mensaje)]);
        });

        if ($this->yaDemostrado($usuario, $chat, $solicitud->telefono_pendiente)) {
            $solicitud->update(['contacto_confirmado_at' => now()]);
            $this->enviarCodigo($solicitud);

            return;
        }

        $this->pedirContacto($chat, $usuario);
    }

    /** Se dice de quién es la cuenta: si el enlace lo mandó otra persona, quien lo abre puede darse cuenta. */
    private function pedirContacto(string $chat, User $usuario): bool
    {
        return $this->enviar($chat, "Toca el botón de abajo para confirmar tu número de teléfono en KikiiTick. Después te enviaré tu código.\n\n"
            .'Cuenta: '.$this->correoEnmascarado((string) $usuario->correo)
            ."\nSi no fuiste tú quien lo pidió, no compartas tu número ni ningún código.", $this->tecladoDeContacto());
    }

    /**
     * El contacto compartido: si es el propio y coincide, se envía el código.
     *
     * @param  array<string,mixed>  $contacto
     * @param  array<string,mixed>  $mensaje
     */
    private function recibirContacto(string $chat, array $contacto, array $mensaje): void
    {
        $resultado = DB::transaction(function () use ($chat, $contacto, $mensaje) {
            $solicitud = TelefonoVerificacion::vigentes()->where('chat_id', $chat)->lockForUpdate()->latest('id')->first();
            if (! $solicitud || ! $solicitud->usuario) {
                return ['sin_solicitud'];
            }
            if ($solicitud->contacto_confirmado_at) {
                return ['repetido'];
            }
            // Telegram solo pone en `contact.user_id` al dueño del número: un contacto reenviado no sirve.
            if (! isset($contacto['user_id']) || (string) $contacto['user_id'] !== (string) data_get($mensaje, 'from.id')) {
                return $this->fallar($solicitud, 'ajeno');
            }
            if (Telefono::deContacto((string) ($contacto['phone_number'] ?? '')) !== $solicitud->telefono_pendiente) {
                return $this->fallar($solicitud, 'distinto');
            }
            if ($this->numeroOcupado($solicitud->telefono_pendiente, $solicitud->usuario_id)) {
                $solicitud->delete();

                return ['ocupado'];
            }

            $solicitud->update(['contacto_confirmado_at' => now(), 'telegram_username' => $this->nombreEnTelegram($mensaje)]);

            return ['coincide', $solicitud];
        });

        match ($resultado[0]) {
            'coincide' => $this->enviarCodigo($resultado[1]),
            'repetido' => $this->enviar($chat, 'Ya te envié el código: escríbelo en KikiiTick.', $this->sinTeclado()),
            'ajeno' => $this->enviar($chat, "Ese contacto no es el tuyo. Usa el botón «Compartir mi número» para enviar el número de esta cuenta de Telegram.{$resultado[1]}", $resultado[2] ? $this->tecladoDeContacto() : $this->sinTeclado()),
            'distinto' => $this->enviar($chat, "El número de tu Telegram no coincide con el que escribiste en KikiiTick ({$resultado[3]}).\n\n"
                .'Si lo escribiste mal, corrígelo en tu perfil y vuelve a pedir el código: '.FrontendUrl::base()."/perfil/datos{$resultado[1]}", $resultado[2] ? $this->tecladoDeContacto() : $this->sinTeclado()),
            'ocupado' => $this->enviar($chat, 'Ese número ya está verificado en otra cuenta de KikiiTick.', $this->sinTeclado()),
            default => $this->enviar($chat, 'No hay ninguna verificación pendiente o ya venció. Pide el código de nuevo desde «Mi perfil» en KikiiTick.', $this->sinTeclado()),
        };
    }

    /** @return array{0:string, 1:string, 2:bool, 3:string} motivo, texto sobre los intentos, si puede reintentar y número esperado */
    private function fallar(TelefonoVerificacion $solicitud, string $motivo): array
    {
        $solicitud->increment('contacto_intentos');
        $quedan = self::INTENTOS - $solicitud->contacto_intentos;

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

    /** Esta conversación ya demostró, compartiendo su contacto, que ese número es suyo. */
    private function yaDemostrado(User $usuario, string $chat, string $telefono): bool
    {
        return $usuario->telegram_chat_id === $chat && $usuario->telegram_telefono_hash === Telefono::huella($telefono);
    }

    /** @param  array<string,mixed>  $mensaje */
    private function nombreEnTelegram(array $mensaje): ?string
    {
        return Str::limit((string) data_get($mensaje, 'from.username'), 64, '') ?: null;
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
