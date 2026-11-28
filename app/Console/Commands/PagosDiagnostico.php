<?php

namespace App\Console\Commands;

use App\Services\MercadoPagoService;
use App\Support\FrontendUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * RF-22 · Diagnóstico de la integración con Mercado Pago: qué variables hay, qué URLs se enviarán y si el token
 * funciona. Nunca imprime un secreto completo (el token se enmascara a prefijo + 4 últimos caracteres).
 */
class PagosDiagnostico extends Command
{
    protected $signature = 'kikiitick:pagos-diagnostico {--sin-red : No llama a Mercado Pago para validar el token}';

    protected $description = 'Revisa la configuración de Mercado Pago (variables, URLs públicas y validez del token) sin mostrar secretos.';

    public function handle(MercadoPagoService $mercadoPago): int
    {
        $token = trim((string) config('services.mercadopago.access_token'));
        $webhook = trim((string) config('services.mercadopago.webhook_secret'));
        $publica = trim((string) config('services.mercadopago.public_key'));
        $frontend = rtrim(trim((string) config('app.frontend_url')), '/');
        $backend = url('/api/pagos/webhook');
        $problemas = 0;

        $this->line('Entorno: <info>'.app()->environment().'</info>');
        $this->newLine();

        // — variables —
        if ($token === '') {
            $this->linea(false, 'MERCADOPAGO_ACCESS_TOKEN', 'ausente → créalo en «Tus integraciones» → Credenciales (usa credenciales de PRUEBA en local) y ponlo en .env');
            $problemas++;
        } else {
            $this->linea(true, 'MERCADOPAGO_ACCESS_TOKEN', 'presente ('.$this->enmascarar($token).')');
        }

        if ($webhook === '') {
            $this->linea(false, 'MERCADOPAGO_WEBHOOK_SECRET', 'ausente → sin él /api/pagos/webhook responde 401; los pagos solo se confirman por reconciliación (cada 10 min). Obligatorio en producción; en local solo sirve con túnel HTTPS.');
            if (app()->isProduction()) {
                $problemas++;
            }
        } else {
            $this->linea(true, 'MERCADOPAGO_WEBHOOK_SECRET', 'presente');
        }

        $this->line('  · Prefijo de external_reference: '.$mercadoPago->prefijoReferencia().' (debe ser distinto en cada instalación que use esta cuenta)');
        $this->line('  · MERCADOPAGO_PUBLIC_KEY: '.($publica === '' ? 'ausente' : 'presente').' (no se usa con Checkout Pro; solo haría falta con Bricks)');
        $this->newLine();

        // — URLs: Mercado Pago rechaza auto_return y notification_url si no son https con dominio real —
        $frontPublico = FrontendUrl::esPublicaHttps(FrontendUrl::base());
        $backPublico = FrontendUrl::esPublicaHttps($backend);
        $this->linea($frontPublico, 'FRONTEND_URL', ($frontend ?: 'vacía').($frontPublico ? ' → se envía auto_return (vuelve solo a /confirmacion)' : ' → no es https con dominio real (IP, http o localhost): se omite auto_return (el comprador debe pulsar «Volver al sitio»)'), advertencia: true);
        $this->linea($backPublico, 'APP_URL (webhook)', $backend.($backPublico ? ' → se envía notification_url' : ' → no es https con dominio real (IP, http o localhost): se omite notification_url (el webhook nunca llega; usa un túnel HTTPS o kikiitick:simular-pago)'), advertencia: true);
        $this->newLine();

        // — validación real del token —
        if ($token !== '' && ! $this->option('sin-red')) {
            try {
                $r = Http::withToken($token)->timeout(10)->acceptJson()->get('https://api.mercadopago.com/users/me');
                if ($r->successful()) {
                    $this->linea(true, 'Token', 'válido para la cuenta «'.($r->json('nickname') ?? $r->json('email') ?? 'sin nombre').'»');
                } else {
                    $this->linea(false, 'Token', "Mercado Pago respondió {$r->status()} → revisa que sea el Access Token de la aplicación correcta");
                    $problemas++;
                }
            } catch (\Throwable $e) {
                $this->linea(false, 'Token', 'no se pudo consultar Mercado Pago ('.$e->getMessage().'); repite con --sin-red para omitir esta prueba');
                $problemas++;
            }
        }

        $this->newLine();
        $this->line($mercadoPago->estaConfigurado() ? '<info>El pago en línea está habilitado.</info>' : '<error>El pago en línea está DESHABILITADO: «Pagar» responderá 503 hasta que se configure el token.</error>');
        $this->line('<comment>El código no deduce producción/sandbox por el prefijo del token: confirma el tipo de credencial en el panel de Mercado Pago.</comment>');

        return $problemas === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function linea(bool $ok, string $nombre, string $detalle, bool $advertencia = false): void
    {
        $marca = $ok ? '<info>✔</info>' : ($advertencia ? '<comment>!</comment>' : '<error>✖</error>');
        $this->line("  {$marca} {$nombre}: {$detalle}");
    }

    /** `APP_USR-…abcd`: prefijo hasta el primer guion y los 4 últimos caracteres; nunca el resto. */
    private function enmascarar(string $token): string
    {
        $pos = strpos($token, '-');
        $prefijo = $pos !== false && $pos < 10 ? substr($token, 0, $pos + 1) : '';

        return $prefijo.'…'.substr($token, -4);
    }
}
