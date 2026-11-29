<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\OtpService;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Códigos de seguridad y verificación del teléfono con el bot de Telegram. */
class SeguridadCuentaController extends Controller
{
    private const MINUTOS = 10;

    public function __construct(private readonly OtpService $otp, private readonly TelegramService $telegram, private readonly AuditoriaService $auditoria) {}

    public function estado(Request $request): JsonResponse
    {
        $u = $request->user();

        return response()->json([
            'otp_exigido' => $this->otp->exigido($u), 'canal' => $this->otp->canal($u),
            'contrasena_disponible' => $this->otp->puedeEntregar($u),
            'telefono_verificado' => $u->telefono_verificado_at !== null,
            'telegram' => $this->telegram->configurado() ? 'disponible' : ($this->telegram->simulado() ? 'simulado' : 'no_configurado'),
        ]);
    }

    public function enviarCodigo(Request $request): JsonResponse
    {
        $proposito = $request->validate(['proposito' => ['required', 'string', Rule::in(['contrasena', 'expediente'])]])['proposito'];
        abort_unless($this->otp->exigido($request->user(), $proposito), 422, 'No hace falta un código para esta acción.');
        $canales = $this->otp->enviar($request->user(), $proposito);
        $destinos = implode(' y ', array_map(fn ($c) => $c === 'telegram' ? 'por Telegram' : 'a tu correo', $canales));

        // El código NUNCA va en la respuesta.
        return response()->json([
            'message' => "Te enviamos un código {$destinos}.", 'canales' => $canales, 'canal' => $canales[0],
            'expira_en' => OtpService::MINUTOS * 60, 'reenviar_en' => OtpService::ESPERA_REENVIO,
        ]);
    }

    /** Paso 1: genera el enlace al bot (o, en modo simulado, el código en el log). */
    public function vincular(Request $request): JsonResponse
    {
        $u = $request->user();
        if (! preg_match('/^\d{10}$/', (string) $u->telefono)) {
            return response()->json(['message' => 'Guarda primero tu teléfono de 10 dígitos.', 'errors' => ['telefono' => ['Guarda primero tu teléfono de 10 dígitos.']]], 422);
        }

        if ($this->telegram->simulado()) {
            $this->guardarCodigo($u, 'simulado');

            return response()->json(['modo' => 'simulado', 'message' => 'Modo de prueba: el código está en el registro del servidor.']);
        }
        abort_unless($this->telegram->configurado(), 503, 'La verificación por Telegram todavía no está configurada.');

        $token = Str::random(32);
        Cache::put("tg:token:{$token}", $u->id, now()->addMinutes(self::MINUTOS));

        return response()->json(['modo' => 'telegram', 'enlace' => $this->telegram->enlace($token), 'message' => 'Abre el bot, comparte tu contacto y escribe aquí el código.']);
    }

    /** Paso 2: el código que el bot envió marca el teléfono como verificado. */
    public function confirmar(Request $request): JsonResponse
    {
        $codigo = $request->validate(['codigo' => ['required', 'string', 'size:6']])['codigo'];
        $u = $request->user();
        $clave = "tg:codigo:{$u->id}";

        // Una comprobación a la vez: peticiones simultáneas no pueden superar los 5 intentos.
        $dato = Cache::lock("{$clave}:candado", 10)->block(5, function () use ($clave, $codigo, $u) {
            $dato = Cache::get($clave);

            if (! $dato || $dato['telefono'] !== $u->telefono || ! Hash::check($codigo, $dato['hash'] ?? '')) {
                if ($dato) {
                    $dato['intentos']++;
                    $dato['intentos'] >= 5 ? Cache::forget($clave) : Cache::put($clave, $dato, now()->addMinutes(self::MINUTOS));
                }

                return null;
            }

            Cache::forget($clave);

            return $dato;
        });

        if (! $dato) {
            return response()->json(['message' => 'El código no es correcto o venció.', 'errors' => ['codigo' => ['El código no es correcto o venció.']]], 422);
        }

        $u->forceFill(['telefono_verificado_at' => now(), 'telegram_chat_id' => $dato['chat_id'] === 'simulado' ? null : $dato['chat_id']])->save();
        $this->auditoria->registrar('AUDITORIA_PERFIL', 'Teléfono verificado', ['modo' => $dato['chat_id'] === 'simulado' ? 'simulado' : 'telegram'], 'INFO', $u, 'usuario', $u->id);

        return response()->json(['message' => 'Teléfono verificado.', 'user' => $u->fresh()]);
    }

    /**
     * Webhook del bot. Autenticado con la cabecera secreta. El teléfono solo se da por bueno si la persona comparte SU
     * propio contacto (Telegram lo certifica) y coincide con el de la cuenta.
     */
    public function webhook(Request $request): JsonResponse
    {
        $secreto = (string) config('services.telegram.webhook_secret');
        abort_unless($secreto !== '' && hash_equals($secreto, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 401);

        $m = $request->input('message', []);
        $chat = (string) data_get($m, 'chat.id', '');
        if ($chat === '' || data_get($m, 'chat.type') !== 'private') {
            return response()->json(['ok' => true]);
        }

        if (preg_match('/^\/start ([A-Za-z0-9]{32})$/', (string) data_get($m, 'text', ''), $h) && ($id = Cache::pull("tg:token:{$h[1]}"))) {
            Cache::put("tg:chat:{$chat}", $id, now()->addMinutes(self::MINUTOS));
            $this->telegram->enviar($chat, 'Para verificar tu número, pulsa «Compartir mi teléfono».', ['reply_markup' => [
                'keyboard' => [[['text' => 'Compartir mi teléfono', 'request_contact' => true]]], 'one_time_keyboard' => true, 'resize_keyboard' => true,
            ]]);
        } elseif ($contacto = data_get($m, 'contact')) {
            $u = ($id = Cache::get("tg:chat:{$chat}")) ? User::find($id) : null;
            $propio = (string) data_get($contacto, 'user_id') === (string) data_get($m, 'from.id');
            $numero = substr((string) preg_replace('/\D/', '', (string) data_get($contacto, 'phone_number')), -10);
            if (! $u) {
                $this->telegram->enviar($chat, 'El enlace venció. Genera uno nuevo desde tu perfil en KikiiTick.');
            } elseif (! $propio || $numero !== $u->telefono) {
                $this->telegram->enviar($chat, 'Ese número no coincide con el de tu cuenta. Revisa tu perfil e inténtalo de nuevo.', ['reply_markup' => ['remove_keyboard' => true]]);
            } else {
                $codigo = $this->guardarCodigo($u, $chat);
                Cache::forget("tg:chat:{$chat}");
                $this->telegram->enviar($chat, "Tu código de KikiiTick es {$codigo}. Vence en ".self::MINUTOS.' minutos.', ['reply_markup' => ['remove_keyboard' => true]]);
            }
        }

        return response()->json(['ok' => true]);
    }

    private function guardarCodigo(User $u, string $chat): string
    {
        $codigo = (string) random_int(100000, 999999);
        Cache::put("tg:codigo:{$u->id}", ['hash' => Hash::make($codigo), 'chat_id' => $chat, 'telefono' => $u->telefono, 'intentos' => 0], now()->addMinutes(self::MINUTOS));
        if ($chat === 'simulado') {
            Log::info("[Telegram simulado] Código de verificación para el usuario {$u->id}: {$codigo}");
        }

        return $codigo;
    }
}
