<?php

declare(strict_types=1);

namespace App\Support;

/** Única forma de construir enlaces al frontend (correos, notificaciones, Mercado Pago): esquema obligatorio y sin barra final. */
final class FrontendUrl
{
    public static function base(): string
    {
        $url = trim((string) config('app.frontend_url'));
        if ($url !== '' && ! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        return rtrim($url, '/');
    }

    /** `FrontendUrl::para('/mis-solicitudes/5')` → `https://dominio/mis-solicitudes/5` */
    public static function para(string $ruta = '/'): string
    {
        return self::base().'/'.ltrim($ruta, '/');
    }
}
