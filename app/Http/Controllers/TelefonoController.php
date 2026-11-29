<?php

namespace App\Http\Controllers;

use App\Models\TelefonoVerificacion;
use App\Services\TelegramBotService;
use App\Support\Telefono;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Verificación del teléfono con el bot de Telegram: lo que hace la web y lo que llega del bot. */
class TelefonoController extends Controller
{
    public function __construct(private readonly TelegramBotService $bot) {}

    public function iniciar(Request $request): JsonResponse
    {
        abort_unless($this->bot->configurado(), 503, 'La verificación por Telegram todavía no está configurada.');

        $usuario = $request->user();
        $datos = $request->validate(['telefono' => ['nullable', 'string', 'max:20']]);
        $telefono = Telefono::normalizar($datos['telefono'] ?? $usuario->telefono);
        if (! $telefono) {
            return response()->json(['message' => Telefono::MENSAJE, 'errors' => ['telefono' => [Telefono::MENSAJE]]], 422);
        }
        if ($telefono === $usuario->telefono && $usuario->telefono_verificado_at) {
            return response()->json(['message' => 'Ese número ya está verificado.'], 409);
        }

        if ($this->bot->sinCodigosDisponibles($usuario->id)) {
            return $this->topeDeCodigos();
        }

        $espera = "tg:espera:{$usuario->id}";
        if (! Cache::add($espera, now()->addSeconds(TelegramBotService::ESPERA_REENVIO)->timestamp, TelegramBotService::ESPERA_REENVIO)) {
            $segundos = max(1, (int) Cache::get($espera) - now()->timestamp);

            return response()->json(['message' => "Acabas de pedir un enlace. Espera {$segundos} segundos para pedir otro.", 'reenviar_en' => $segundos], 429)
                ->header('Retry-After', (string) $segundos);
        }

        try {
            return response()->json($this->bot->iniciar($usuario, $telefono), 201);
        } catch (\Throwable $e) {
            Cache::forget($espera);   // no se generó nada: se puede corregir el número sin esperar
            throw $e;
        }
    }

    /** El código que el bot envió a Telegram, escrito en KikiiTick, verifica el teléfono. */
    public function confirmar(Request $request): JsonResponse
    {
        $codigo = $request->validate(['codigo' => ['required', 'string', 'digits:6']])['codigo'];
        $this->bot->confirmar($request->user(), $codigo);

        return response()->json(['message' => 'Número verificado.', 'user' => $request->user()->fresh()]);
    }

    /** Otro código para la solicitud en curso (60 s entre envíos; el anterior deja de servir). */
    public function reenviar(Request $request): JsonResponse
    {
        $solicitud = TelefonoVerificacion::vigentes()->where('usuario_id', $request->user()->id)->latest('id')->first();
        if (! $solicitud || ! $solicitud->contacto_confirmado_at) {
            return response()->json(['message' => 'Primero abre el bot y comparte tu número para recibir el código.'], 409);
        }
        if (($segundos = $this->espera($solicitud)) > 0) {
            return response()->json(['message' => "Acabamos de enviarte un código. Espera {$segundos} segundos.", 'reenviar_en' => $segundos], 429)
                ->header('Retry-After', (string) $segundos);
        }
        if ($this->bot->sinCodigosDisponibles($request->user()->id)) {
            return $this->topeDeCodigos();
        }
        if (! $this->bot->enviarCodigo($solicitud)) {
            return response()->json(['message' => 'No pudimos enviarte el código. Inténtalo más tarde.'], 503);
        }

        return response()->json(['message' => 'Te enviamos un código nuevo por Telegram.', 'reenviar_en' => TelegramBotService::ESPERA_REENVIO]);
    }

    private function topeDeCodigos(): JsonResponse
    {
        return response()->json(['message' => 'Pediste demasiados códigos. Inténtalo de nuevo en una hora.'], 429)->header('Retry-After', '3600');
    }

    private function espera(TelefonoVerificacion $solicitud): int
    {
        $desde = $solicitud->codigo_enviado_at;

        return $desde ? max(0, TelegramBotService::ESPERA_REENVIO - (int) $desde->diffInSeconds(now())) : 0;
    }

    /** Consulta ligera: la web la repite mientras la persona está en Telegram. */
    public function estado(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $pendiente = TelefonoVerificacion::vigentes()->where('usuario_id', $usuario->id)->latest('id')->first();

        return response()->json([
            'telegram' => $this->bot->configurado() ? 'disponible' : 'no_configurado',
            'telefono' => $usuario->telefono,
            'verificado' => $usuario->telefono_verificado_at !== null,
            'por_telegram' => $usuario->telegram_chat_id !== null && $usuario->telefono_verificado_at !== null,
            'telegram_username' => $usuario->telegram_username,
            'pendiente' => $pendiente ? [
                'telefono' => $pendiente->telefono_pendiente,
                'expires_in' => max(0, (int) now()->diffInSeconds($pendiente->expires_at)),
                'paso' => $pendiente->paso(), // abrir | contacto | codigo
                'codigo_activo' => $pendiente->codigo_hash !== null && $pendiente->codigo_expira_at?->isFuture(),
                'reenviar_en' => $this->espera($pendiente),
                'intentos_restantes' => TelegramBotService::INTENTOS - $pendiente->intentos,
            ] : null,
        ]);
    }

    public function desvincular(Request $request): JsonResponse
    {
        $this->bot->desvincular($request->user());

        return response()->json(['message' => 'Desvinculamos tu Telegram. Tu teléfono quedó sin verificar.', 'user' => $request->user()->fresh()]);
    }

    /** Webhook oficial de Telegram: público, autenticado con la cabecera secreta que se registró con `setWebhook`. */
    public function webhook(Request $request): JsonResponse
    {
        $secreto = (string) config('services.telegram.webhook_secret');
        abort_unless($secreto !== '' && hash_equals($secreto, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 401);

        try {
            if (is_array($mensaje = $request->input('message'))) {
                $this->bot->atender($mensaje);
            }
        } catch (\Throwable $e) {
            // Siempre 200: un error propio no debe hacer que Telegram reintente el mismo mensaje sin fin.
            Log::error('Error al atender un mensaje del bot de Telegram.', ['error' => $e::class, 'linea' => basename($e->getFile()).':'.$e->getLine()]);
        }

        return response()->json(['ok' => true]);
    }
}
