<?php

namespace App\Services;

use App\Models\Acceso;
use App\Models\AsientoEvento;

/**
 * Firma HMAC de cada boleto (Acceso). Liga criptográficamente el token del QR con la venta, el
 * evento y la butaca exacta; el escáner la recomputa desde la BD y rechaza boletos cuyo registro
 * haya sido alterado o fabricado fuera del flujo de compra.
 */
class AccesoSeguridad
{
    public static function firmar(int $ventaId, int $eventoId, int $asientoEventoId, string $tokenQr): string
    {
        return hash_hmac('sha256', implode('|', ['v2', $ventaId, $eventoId, $asientoEventoId, $tokenQr]), (string) config('app.key'));
    }

    /** true si la firma coincide con la venta, el evento y la butaca reales del boleto. */
    public static function esValido(Acceso $acceso): bool
    {
        if (! $acceso->asiento_evento_id) {
            return false; // un boleto sin butaca no pudo emitirlo el flujo de compra
        }

        $seat = AsientoEvento::find($acceso->asiento_evento_id);
        if (! $seat) {
            return false;
        }

        // La clave de evento impresa en el boleto debe coincidir con el evento real de su butaca.
        if ((string) $seat->evento_id !== (string) $acceso->clave_evento) {
            return false;
        }

        $esperado = self::firmar((int) $acceso->venta_id, (int) $seat->evento_id, (int) $acceso->asiento_evento_id, (string) $acceso->token_qr);

        return hash_equals($esperado, (string) $acceso->hash_seguridad);
    }
}
