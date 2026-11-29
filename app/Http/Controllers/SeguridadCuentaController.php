<?php

namespace App\Http\Controllers;

use App\Services\OtpService;
use App\Services\TelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Códigos de seguridad de las acciones sensibles. La verificación del teléfono está en `TelefonoController`. */
class SeguridadCuentaController extends Controller
{
    public function __construct(private readonly OtpService $otp, private readonly TelegramBotService $telegram) {}

    public function estado(Request $request): JsonResponse
    {
        $u = $request->user();

        return response()->json([
            'otp_exigido' => $this->otp->exigido($u), 'canal' => $this->otp->canal($u),
            'contrasena_disponible' => $this->otp->puedeEntregar($u),
            'telefono_verificado' => $u->telefono_verificado_at !== null,
            'telegram' => $this->telegram->configurado() ? 'disponible' : 'no_configurado',
        ]);
    }

    public function enviarCodigo(Request $request): JsonResponse
    {
        $proposito = $request->validate(['proposito' => ['required', 'string', Rule::in(['contrasena', 'expediente'])]])['proposito'];
        abort_unless($this->otp->exigido($request->user(), $proposito), 422, 'No hace falta un código para esta acción.');
        $canales = $this->otp->enviar($request->user(), $proposito);
        $destinos = implode(' y ', array_map(fn ($c) => $c === 'telegram' ? 'por Telegram' : 'a tu correo', $canales));

        // El código NUNCA va en la respuesta.
        return response()->json([
            'message' => "Te enviamos un código {$destinos}.", 'canales' => $canales, 'canal' => $canales[0],
            'expira_en' => OtpService::MINUTOS * 60, 'reenviar_en' => OtpService::ESPERA_REENVIO,
        ]);
    }
}
