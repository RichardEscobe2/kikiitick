<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 🛡️ Forzar HTTPS según la PETICIÓN REAL (request()->isSecure()), no según
        // config('app.url'). APP_URL apunta permanentemente al túnel ngrok (lo
        // necesitan MercadoPagoService y config/cors.php para webhooks/redirects),
        // así que un chequeo basado en config('app.url') fuerza https:// SIEMPRE,
        // incluso sirviendo por http://localhost — Nginx solo escucha en el puerto
        // 80 (sin TLS, ver docker/nginx/default.conf), así que los assets con
        // https:// forzado quedaban inalcanzables (CORS/MIME errors en el navegador).
        // request()->isSecure() sigue detectando correctamente el acceso real por
        // ngrok (HTTPS de verdad en el navegador) sin romper el acceso local.
        if (request()->isSecure()) {
            URL::forceScheme('https');
        }

        // OWASP A05: en producción JAMÁS se muestran trazas ni rutas internas, aunque `.env` traiga APP_DEBUG=true por error.
        if ($this->app->isProduction()) {
            config(['app.debug' => false]);
        }

        // Login y registro: límite por IP Y por IP+correo (un atacante no puede probar muchas contraseñas de UNA cuenta
        // repartiéndolas, ni agotar el contador de otras cuentas de la misma IP).
        RateLimiter::for('auth-throttle', function (Request $request) {
            $maxAttempts = (int) config('kikitick.auth_throttle_por_minuto', app()->environment('production') ? 5 : 20);

            return [
                Limit::perMinute($maxAttempts)->by($request->ip()),
                Limit::perMinute($maxAttempts)->by('auth:'.$request->ip().'|'.self::correoDe($request)),
            ];
        });

        // Envío de códigos por correo y recuperación de contraseña: 3/min por IP+correo (evita el spam de correos a un tercero).
        RateLimiter::for('correo-codigos', fn (Request $request) => Limit::perMinute(3)->by('codigos:'.$request->ip().'|'.self::correoDe($request)));

        // Reserva y compra (online y POS): contador propio por usuario, para que un script no acapare butacas ni pruebe órdenes.
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute((int) config('kikitick.checkout_throttle_por_minuto', 30))
            ->by('checkout:'.($request->user()?->id ?? $request->ip())));

        // Escaneo de QR en puerta: por usuario del escáner (un código adivinado a fuerza bruta recibe 429).
        RateLimiter::for('validar-acceso', fn (Request $request) => Limit::perMinute((int) config('kikitick.acceso_throttle_por_minuto', 120))
            ->by('acceso:'.($request->user()?->id ?? $request->ip())));

        // Webhook de Mercado Pago: por IP (la autenticidad la da la firma HMAC; esto solo acota el ruido).
        RateLimiter::for('webhook-pagos', fn (Request $request) => Limit::perMinute(120)->by('webhook:'.$request->ip()));

        // Bot de Telegram: todos los mensajes llegan desde sus servidores; la autenticidad la da la cabecera secreta.
        RateLimiter::for('webhook-telegram', fn (Request $request) => Limit::perMinute(240)->by('telegram:'.$request->ip()));

        // Límite estándar de la API: contador PROPIO por usuario (o por IP sin sesión). Un `throttle:60,1` sin nombre
        // compartiría contador con todo el tráfico sin nombre de la misma IP.
        RateLimiter::for('api-estandar', fn (Request $request) => Limit::perMinute((int) config('kikitick.api_throttle_por_minuto', 60))
            ->by('api:'.($request->user()?->id ?? $request->ip())));

        // Resto de rutas con sesión: tope amplio por persona (las pantallas hacen varias consultas a la vez).
        RateLimiter::for('api-autenticada', fn (Request $request) => Limit::perMinute((int) config('kikitick.api_autenticada_por_minuto', 600))
            ->by('sesion:'.($request->user()?->id ?? $request->ip())));

        // RF-22: en producción, una advertencia al arrancar si faltan credenciales de Mercado Pago (sin el secreto del webhook
        // este responde 401 y los pagos solo se confirman por reconciliación programada).
        if ($this->app->isProduction() && ! $this->app->runningInConsole()) {
            $faltan = array_keys(array_filter([
                'MERCADOPAGO_ACCESS_TOKEN' => trim((string) config('services.mercadopago.access_token')) === '',
                'MERCADOPAGO_WEBHOOK_SECRET' => trim((string) config('services.mercadopago.webhook_secret')) === '',
            ]));
            if ($faltan) {
                Log::warning('Mercado Pago sin configurar por completo en producción: '.implode(', ', $faltan).'. Ejecuta «php artisan kikiitick:pagos-diagnostico».');
            }
        }

        // OTP y restablecimiento: 5 intentos por minuto por IP + correo, con contador PROPIO. Un `throttle:5,1` sin nombre
        // comparte contador con todo el tráfico `throttle:N,1` sin nombre de la misma IP (cartelera, catálogos…) y el usuario
        // recién registrado recibía «Too Many Attempts» al validar su código. El tope por IP frena el barrido de correos.
        RateLimiter::for('otp-throttle', fn (Request $request) => [
            Limit::perMinute(5)->by('otp:'.$request->ip().'|'.self::correoDe($request)),
            Limit::perMinute(30)->by('otp-ip:'.$request->ip()),
        ]);

        // Aclaraciones de una solicitud: 10 mensajes por minuto por usuario (contador propio).
        RateLimiter::for('aclaraciones', fn (Request $request) => Limit::perMinute(10)->by('aclaraciones:'.($request->user()?->id ?? $request->ip())));

        // Cambio de contraseña: 5 intentos por minuto POR USUARIO con contador propio. Un `throttle:5,1` sin nombre compartiría
        // el contador con todas las demás rutas limitadas del mismo usuario y lo bloquearía tras unas cuantas peticiones normales.
        RateLimiter::for('cambio-contrasena', fn (Request $request) => Limit::perMinute(5)->by('contrasena:'.($request->user()?->id ?? $request->ip())));
    }

    /** Correo para la llave de un límite. Lo manda el cliente: si no es texto (arreglo, objeto) cuenta como vacío. */
    private static function correoDe(Request $request): string
    {
        $correo = $request->input('correo');

        return is_string($correo) ? strtolower($correo) : '';
    }
}
