<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePerfilRequest;
use App\Models\TelefonoVerificacion;
use App\Rules\ReglasContrasena;
use App\Services\AuditoriaService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    /**
     * PATCH /api/user/perfil — actualización parcial del perfil del propio
     * usuario autenticado (nombre y teléfono; los datos fiscales van en /api/perfil/datos-fiscales). 'correo' y 'rol' NUNCA se
     * aceptan aquí (no están en las reglas de UpdatePerfilRequest ni se leen
     * de $request->all()) — cambiar el correo o el rol de la propia cuenta
     * son acciones distintas y más sensibles, fuera de alcance de este
     * endpoint de auto-servicio.
     */
    public function actualizarPerfil(UpdatePerfilRequest $request)
    {
        $usuario = $request->user();
        $telefonoAnterior = $usuario->telefono;
        $usuario->update($request->validated());
        // Un número nuevo no hereda la verificación del anterior.
        if ($usuario->telefono !== $telefonoAnterior) {
            // La conversación sigue vinculada (el bot podrá escribirle), pero deja de recibir códigos hasta verificar.
            $usuario->forceFill(['telefono_verificado_at' => null])->save();
            TelefonoVerificacion::where('usuario_id', $usuario->id)->delete();
        }

        app(AuditoriaService::class)->registrar('AUDITORIA_PERFIL', 'Perfil actualizado', [
            'campos' => array_keys($request->validated()),
        ], 'INFO', $usuario, 'usuario', $usuario->id);

        return response()->json([
            'message' => 'Perfil actualizado correctamente.',
            'user' => $usuario->fresh(),
        ], 200);
    }

    /**
     * PUT /api/user/contrasena — cambio de contraseña del propio usuario. Exige la contraseña actual y un código OTP de
     * un solo uso (una sesión robada no basta para cambiarla), y que la nueva sea distinta y esté confirmada. Nunca se registra la contraseña.
     */
    public function cambiarContrasena(Request $request)
    {
        $datos = $request->validate([
            'contrasena_actual' => ['required', 'string', 'max:128'],
            'contrasena' => ['required', 'string', ...ReglasContrasena::reglas(), 'confirmed', 'different:contrasena_actual'],
            'codigo' => ['nullable', 'string', 'max:6'],
        ], ReglasContrasena::mensajes() + [
            'contrasena.confirmed' => 'La confirmación no coincide con la nueva contraseña.',
            'contrasena.different' => 'La nueva contraseña debe ser distinta a la actual.',
        ]);

        $usuario = $request->user();

        if (! Hash::check($datos['contrasena_actual'], $usuario->getAuthPassword())) {
            app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_PASSWORD', 'Cambio de contraseña rechazado: la contraseña actual no coincide', [], 'WARN', $usuario, 'usuario', $usuario->id);

            return response()->json([
                'message' => 'La contraseña actual no es correcta.',
                'errors' => ['contrasena_actual' => ['La contraseña actual no es correcta.']],
            ], 422);
        }

        // Código OTP obligatorio (ver OtpService). Se comprueba al final: un error previo no lo consume.
        app(OtpService::class)->exigir($usuario, 'contrasena', $datos['codigo'] ?? null);

        $usuario->contrasena = Hash::make($datos['contrasena']);
        $usuario->save();

        // RNF-09: las demás sesiones del usuario (otros navegadores o dispositivos) dejan de ser válidas; la actual continúa.
        Auth::guard('web')->logoutOtherDevices($datos['contrasena']);

        app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_PASSWORD', 'Contraseña cambiada por el propio usuario', [], 'INFO', $usuario, 'usuario', $usuario->id);

        return response()->json(['message' => 'Contraseña actualizada correctamente.']);
    }
}
