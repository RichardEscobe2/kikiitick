<?php

use App\Http\Middleware\EnforcePayloadLimits;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForzarHttps;
use App\Http\Middleware\InvalidarSesionSiCambiaContrasena;
use App\Http\Middleware\SanitizeStrings;
use App\Http\Middleware\SecureHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // 🌐 Resolución dinámica de host/esquema (localhost ↔ túnel ngrok): Nginx
        // reenvía X-Forwarded-Proto/Host a PHP-FPM automáticamente (el protocolo
        // FastCGI pasa cualquier header del cliente como HTTP_*), pero Laravel
        // los ignora por defecto hasta que se declara el proxy como confiable.
        // 'at: *' es seguro aquí porque PHP-FPM (puerto 9000) nunca se expone al
        // host ni a internet — solo el contenedor `web` (nuestro propio Nginx)
        // puede alcanzarlo dentro de la red de docker-compose, así que "cualquier
        // IP que llegue a FastCGI" ya es, por construcción, nuestro propio proxy
        // de confianza. Con esto, request()->isSecure() (AppServiceProvider) y
        // request()->getHost() (usado por asset()/url() al quedar ASSET_URL
        // vacío) reflejan correctamente si el acceso real fue por
        // http://localhost o por https://*.ngrok-free.dev, sin tocar .env.
        // 🔐 Proxies de confianza (balanceador / Nginx / Cloudflare): `TRUSTED_PROXIES` admite una lista de IP/CIDR separada por
        // comas. Solo esos proxies pueden fijar `X-Forwarded-For/Proto/Host`; con una IP cualquiera el cliente NO puede falsear
        // su dirección (y con ella el RateLimiter y la bitácora). `*` solo es válido si PHP-FPM únicamente es alcanzable por
        // nuestro propio Nginx y este SOBRESCRIBE `X-Forwarded-For` con `$remote_addr` (ver nota de la Fase 3).
        $proxies = trim((string) env('TRUSTED_PROXIES', '*'));
        $middleware->trustProxies(
            at: $proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // 🔒 La API nunca redirige a una página de inicio de sesión (no existe como ruta del servidor): sin sesión es 401.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');

        // 🔒 Permite que Sanctum reconozca las cookies de sesión en las rutas de la API
        $middleware->statefulApi();

        // 🔒 RNF-09: una sesión deja de valer cuando cambia la contraseña de su usuario (cambio propio con
        // `logoutOtherDevices`, restablecimiento por OTP o por un administrador). Las rutas de la API viven en el grupo `web`,
        // así que el middleware de Sanctum para SPA no aplica: se añade el propio, ligado al guard `web`.
        $middleware->web(append: [InvalidarSesionSiCambiaContrasena::class, SanitizeStrings::class]);

        // 🛡️ Transporte y tamaño: HTTPS obligatorio en producción y tope de bytes por petición (413) antes de procesarla.
        $middleware->prepend([ForzarHttps::class, EnforcePayloadLimits::class]);

        // 🛡️ Cabeceras de seguridad HTTP (OWASP A05) en todas las respuestas
        $middleware->append(SecureHeaders::class);

        // 💳 Webhook de Mercado Pago: petición externa servidor-a-servidor, no puede
        // llevar token CSRF de sesión. Autenticidad verificada en su lugar mediante la
        // firma HMAC del header x-signature (WebhookSignatureValidator del SDK).
        $middleware->preventRequestForgery(except: [
            'api/pagos/webhook',
            'api/telegram/webhook',
        ]);

        // 🛡️ Alias para los middlewares de verificación de rol (RN-02)
        $middleware->alias([
            'rol' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Todo /api/* responde errores en JSON aunque la petición no traiga la cabecera Accept.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // 🛡️ Las Policies lanzan AuthorizationException: se responde 403 en español (con el motivo de la Policy si lo trae).
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                $mensaje = $e->getMessage() === 'This action is unauthorized.' ? 'No tienes permiso para realizar esta acción.' : $e->getMessage();

                return response()->json(['message' => $mensaje], 403);
            }
        });
    })->create();
