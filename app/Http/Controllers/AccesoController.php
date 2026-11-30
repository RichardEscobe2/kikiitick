<?php

namespace App\Http\Controllers;

use App\Enums\Rol;
use App\Models\Acceso;
use App\Models\Evento;
use App\Models\Teatro;
use App\Services\AccesoSeguridad;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Control de acceso en puerta: valida el QR (Acceso.token_qr) de un boleto y lo
 * marca como 'validado' una sola vez. El boleto debe pertenecer a una venta
 * pagada de un evento activo del que el usuario sea responsable.
 */
class AccesoController extends Controller
{
    public function validar(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'codigo' => 'required|string|max:100',
            'evento_id' => 'nullable|integer',
        ]);

        if (Rol::tryFrom($user->rol)?->puedeValidarAccesos() !== true) {
            return $this->respuesta(403, 'no_autorizado', 'No tienes permiso para validar accesos.');
        }

        $codigo = trim($data['codigo']);

        return DB::transaction(function () use ($user, $data, $codigo) {
            $acceso = Acceso::where('token_qr', $codigo)->lockForUpdate()->first();

            // Alternativa manual: número de control (solo si se acota por evento).
            if (! $acceso && ! empty($data['evento_id'])) {
                $candidatos = Acceso::where('numero_control', strtoupper($codigo))
                    ->where('clave_evento', (string) $data['evento_id'])
                    ->lockForUpdate()->limit(2)->get();
                $acceso = $candidatos->count() === 1 ? $candidatos->first() : null;
            }

            if (! $acceso) {
                $this->auditar('invalido', null, $user, $codigo);

                return $this->respuesta(404, 'invalido', 'Boleto no encontrado.');
            }

            $evento = Evento::find((int) $acceso->clave_evento);
            if (! $evento || ! $this->puedeValidar($user, $evento)) {
                return $this->respuesta(403, 'no_autorizado', 'No tienes permiso para validar boletos de este evento.');
            }

            // Integridad: la firma HMAC debe coincidir con venta, evento y butaca reales del boleto.
            if (! AccesoSeguridad::esValido($acceso)) {
                $this->auditar('hash_invalido', $acceso, $user);

                return $this->respuesta(409, 'hash_invalido', 'El boleto no superó la verificación de integridad. No lo admitas y repórtalo.', $acceso, $evento);
            }

            if (! empty($data['evento_id']) && (int) $data['evento_id'] !== $evento->id) {
                $this->auditar('otro_evento', $acceso, $user);

                return $this->respuesta(422, 'otro_evento', "Este boleto es del evento «{$evento->titulo}».", $acceso, $evento);
            }

            if ($evento->estatus !== 'activo') {
                $this->auditar('evento_inactivo', $acceso, $user);

                return $this->respuesta(409, 'evento_inactivo', 'El evento no está activo.', $acceso, $evento);
            }

            // Primero la revocación (reembolso, contracargo, cancelación): es el motivo que la puerta debe leer.
            if ($acceso->estatus === 'revocado') {
                $this->auditar('revocado', $acceso, $user);

                return $this->respuesta(409, 'revocado', 'Este boleto fue revocado.', $acceso, $evento);
            }

            if ($acceso->venta->estatus_pago !== 'pagado') {
                $this->auditar('no_pagado', $acceso, $user);

                return $this->respuesta(409, 'no_pagado', 'La compra de este boleto no está pagada.', $acceso, $evento);
            }

            if ($acceso->estatus === 'validado') {
                $this->auditar('ya_utilizado', $acceso, $user);

                return $this->respuesta(409, 'ya_utilizado', 'Este boleto ya fue utilizado.', $acceso, $evento);
            }

            $acceso->update(['estatus' => 'validado', 'escaneado_at' => now(), 'validado_por_usuario_id' => $user->id]);
            $this->auditar('valido', $acceso, $user);

            return $this->respuesta(200, 'valido', 'Acceso válido.', $acceso, $evento);
        });
    }

    /** Admin: todo. Organizador: sus recintos. Vendedor: recintos de su organizador. */
    private function puedeValidar($user, Evento $evento): bool
    {
        $dueno = Teatro::whereKey($evento->teatro_id)->value('usuario_id');

        return match ($user->rol) {
            Rol::Admin->value => true,
            Rol::Organizador->value => $user->id === $dueno,
            // R-02: la puerta la atiende el personal de acceso del organizador dueño; el cajero (`vendedor`) ya no valida.
            Rol::Acceso->value => $user->organizador_padre_id !== null && (int) $user->organizador_padre_id === (int) $dueno,
            default => false,
        };
    }

    private function respuesta(int $status, string $resultado, string $mensaje, ?Acceso $acceso = null, ?Evento $evento = null)
    {
        $body = ['resultado' => $resultado, 'message' => $mensaje];

        if ($acceso) {
            $body['boleto'] = [
                'zona' => $acceso->seccion_pasillo,
                'fila' => $acceso->fila_palco,
                'asiento' => $acceso->numero_asiento,
                'numero_control' => $acceso->numero_control,
                'evento' => $evento?->titulo,
                'escaneado_at' => $acceso->escaneado_at?->toIso8601String(),
            ];
        }

        return response()->json($body, $status);
    }

    private function auditar(string $resultado, ?Acceso $acceso, $user, ?string $codigo = null): void
    {
        // Nivel: válido = INFO; fraude de integridad = CRIT; el resto (inválido, duplicado, revocado…) = WARN.
        $nivel = match (true) {
            $resultado === 'valido' => 'INFO',
            $resultado === 'hash_invalido' => 'CRIT',
            default => 'WARN',
        };

        app(AuditoriaService::class)->registrar('AUDITORIA_ACCESO', 'escaneo de boleto', [
            'resultado' => $resultado,
            'acceso_id' => $acceso?->id,
            'evento_id' => $acceso?->clave_evento,
            'usuario_id' => $user->id,
            'ip' => request()->ip(),
            // Nunca se registra el token completo de un boleto inexistente/ajeno.
            'codigo' => $codigo ? substr($codigo, 0, 4).'…' : null,
        ], $nivel, $user, $acceso ? 'acceso' : null, $acceso?->id);
    }
}
