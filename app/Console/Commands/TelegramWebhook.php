<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use App\Support\FrontendUrl;
use Illuminate\Console\Command;

class TelegramWebhook extends Command
{
    protected $signature = 'kikiitick:telegram-webhook';

    protected $description = 'Registra en Telegram la URL del webhook del bot (requiere token, usuario, secreto y APP_URL https).';

    public function handle(TelegramService $telegram): int
    {
        $url = rtrim((string) config('app.url'), '/').'/api/telegram/webhook';
        $secreto = (string) config('services.telegram.webhook_secret');
        if (! $telegram->configurado() || $secreto === '' || ! FrontendUrl::esPublicaHttps($url)) {
            $this->error('Faltan TELEGRAM_BOT_TOKEN, TELEGRAM_BOT_USERNAME, TELEGRAM_WEBHOOK_SECRET o una APP_URL https con dominio.');

            return self::FAILURE;
        }

        $ok = $telegram->llamar('setWebhook', ['url' => $url, 'secret_token' => $secreto, 'allowed_updates' => ['message']]);
        $ok ? $this->info("Webhook registrado: {$url}") : $this->error('Telegram rechazó el registro.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
