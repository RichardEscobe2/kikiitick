<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecureHeaders
{
    /**
     * 🛡️ No interfiere con CORS: HandleCors está registrado antes que este middleware en el
     * stack global (bootstrap/app.php) y corta el flujo devolviendo su propia respuesta para
     * peticiones OPTIONS de preflight SIN llegar a invocar $next() — por lo que este middleware
     * nunca se ejecuta en un preflight real. Para peticiones normales, HandleCors decora la
     * respuesta con Access-Control-Allow-* DESPUÉS de que este middleware corre (más cerca del
     * navegador en la cadena), así que sus cabeceras nunca se pisan. El guard de OPTIONS de abajo
     * es una red de seguridad adicional por si el orden del stack cambia en el futuro.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('OPTIONS')) {
            return $response;
        }

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Solo el propio origen: la cámara para el escáner de puerta y la ubicación para elegir ciudad en la portada móvil; el resto, bloqueado.
        $response->headers->set('Permissions-Policy', 'geolocation=(self), microphone=(), payment=(), camera=(self)');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Content-Security-Policy', $this->csp());

        // HSTS solo con APP_ENV=production: nunca en local, donde fijaría https en localhost.
        if (app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        return $response;
    }

    /**
     * Content-Security-Policy compatible con la SPA (Vue + Vite) y con Mercado Pago Checkout Pro, que es una REDIRECCIÓN a
     * mercadopago.com (no se incrusta ni se carga su script): por eso solo se permite enviar formularios y llamar a su API.
     * En desarrollo se añade el servidor de Vite (HMR por ws). `style-src 'unsafe-inline'` es necesario porque Vue aplica
     * estilos en línea; los scripts NO admiten `unsafe-inline`.
     */
    private function csp(): string
    {
        $dev = ! app()->environment('production');
        $vite = $dev ? ' http://localhost:5173 http://127.0.0.1:5173' : '';
        $ws = $dev ? ' ws://localhost:5173 ws://127.0.0.1:5173' : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'{$vite}",
            "style-src 'self' 'unsafe-inline'{$vite}",
            // Imágenes de portada por enlace externo (https), previas locales (blob) y QR generados en el navegador (data).
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:{$vite}",
            "connect-src 'self' https://api.mercadopago.com{$vite}{$ws}",
            "media-src 'self' blob:",
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
            "form-action 'self' https://*.mercadopago.com https://*.mercadopago.com.mx https://*.mercadolibre.com",
        ]);
    }
}
