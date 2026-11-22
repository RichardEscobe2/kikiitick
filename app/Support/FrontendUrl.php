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

    /**
     * ¿Es una URL que Mercado Pago acepta para auto_return / notification_url? Exige esquema https:// y un host con
     * nombre de dominio real: se rechazan IP literales (v4/v6), localhost y hosts sin punto o de red interna.
     */
    public static function esPublicaHttps(string $url): bool
    {
        $partes = parse_url(trim($url));
        if (! is_array($partes) || strtolower($partes['scheme'] ?? '') !== 'https') {
            return false;
        }

        $host = strtolower(trim((string) ($partes['host'] ?? ''), '[]'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }
        if ($host === 'localhost' || ! str_contains($host, '.')) {
            return false;
        }

        return ! preg_match('/\.(localhost|local|internal|lan|test|invalid|example)$/', $host);
    }
}
