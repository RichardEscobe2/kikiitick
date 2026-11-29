<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Cliente mínimo de la API de bots de Telegram. El token nunca se registra en logs. */
class TelegramService
{
    public function configurado(): bool
    {
        return trim((string) config('services.telegram.bot_token')) !== '' && trim((string) config('services.telegram.bot_username')) !== '';
    }

    /** Sin bot, fuera de producción, se simula: el código aparece en el log. En producción jamás. */
    public function simulado(): bool
    {
        return ! $this->configurado() && ! app()->isProduction();
    }

    public function enlace(string $token): string
    {
        return 'https://t.me/'.ltrim((string) config('services.telegram.bot_username'), '@').'?start='.$token;
    }

    /** @param  array<string,mixed>  $extra */
    public function enviar(string $chatId, string $texto, array $extra = []): bool
    {
        return $this->llamar('sendMessage', ['chat_id' => $chatId, 'text' => $texto] + $extra);
    }

    /** @param  array<string,mixed>  $datos */
    public function llamar(string $metodo, array $datos): bool
    {
        if (! $this->configurado()) {
            return false;
        }

        try {
            return Http::timeout(8)->asJson()->post('https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$metodo, $datos)->successful();
        } catch (\Throwable $e) {
            Log::warning('No se pudo contactar a Telegram.', ['metodo' => $metodo, 'error' => $e::class]);

            return false;
        }
    }
}
