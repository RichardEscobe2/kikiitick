<?php

namespace App\Console\Commands;

use App\Services\TelegramBotService;
use App\Support\FrontendUrl;
use Illuminate\Console\Command;

class TelegramWebhook extends Command
{
    protected $signature = 'kikiitick:telegram-webhook {--estado : Solo muestra lo que Telegram tiene registrado}';

    protected $description = 'Registra en Telegram la URL del webhook del bot (requiere token, usuario, secreto y APP_URL https).';

    public function handle(TelegramBotService $telegram): int
    {
        if ($this->option('estado')) {
            return $this->estado($telegram);
        }

        $url = rtrim((string) config('app.url'), '/').'/api/telegram/webhook';
        $secreto = (string) config('services.telegram.webhook_secret');
        if (! $telegram->configurado() || $secreto === '' || ! FrontendUrl::esPublicaHttps($url)) {
            $this->error('Faltan TELEGRAM_BOT_TOKEN, TELEGRAM_BOT_USERNAME, TELEGRAM_WEBHOOK_SECRET o una APP_URL https con dominio.');

            return self::FAILURE;
        }

        $yo = $telegram->llamar('getMe');
        if (! $yo || strcasecmp((string) data_get($yo, 'result.username'), $telegram->usuarioDelBot()) !== 0) {
            $this->error('El token no es válido o no pertenece al bot «'.$telegram->usuarioDelBot().'».');

            return self::FAILURE;
        }

        if (! $telegram->llamar('setWebhook', ['url' => $url, 'secret_token' => $secreto, 'allowed_updates' => ['message']])) {
            $this->error('Telegram rechazó el registro.');

            return self::FAILURE;
        }
        $this->info("Webhook registrado: {$url}");

        return $this->estado($telegram);
    }

    private function estado(TelegramBotService $telegram): int
    {
        $info = $telegram->llamar('getWebhookInfo');
        if (! $info) {
            $this->error('No se pudo consultar a Telegram (revisa el token).');

            return self::FAILURE;
        }
        $this->line('url: '.data_get($info, 'result.url'));
        $this->line('pendientes: '.data_get($info, 'result.pending_update_count', 0));
        $this->line('último error: '.(data_get($info, 'result.last_error_message') ?: '(ninguno)'));

        return self::SUCCESS;
    }
}
