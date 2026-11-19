<?php

namespace App\Http\Controllers;

use App\Services\AuditoriaService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminController extends Controller
{
    // Obtener la lista completa de usuarios
    public function index()
    {
        $usuarios = User::select('id', 'nombre', 'correo', 'rol', 'created_at')
                        ->orderBy('id', 'desc')
                        ->get();

        return response()->json($usuarios);
    }

    // Cambiar el rol de un usuario
    public function cambiarRol(Request $request, $id)
    {
        $request->validate([
            // 'vendedor' (Módulo 5, RF-10/RN-09): personal autorizado para vender en taquilla
            'rol' => ['required', \Illuminate\Validation\Rule::in(\App\Enums\Rol::values())]
        ]);

        $usuario = User::findOrFail($id);
        $rolAnterior = $usuario->rol;
        $usuario->rol = $request->rol;
        $usuario->save();

        app(AuditoriaService::class)->registrar('AUDITORIA_USUARIO', 'Rol de usuario modificado', [
            'target_user' => $usuario->id, 'rol_anterior' => $rolAnterior, 'rol_nuevo' => $usuario->rol,
        ], 'INFO', $request->user(), 'usuario', $usuario->id);

        return response()->json([
            'mensaje' => 'Rol actualizado correctamente',
            'usuario' => $usuario
        ]);
    }

    // Eliminar lógicamente a un usuario
    public function destroy(Request $request, $id)
    {
        $usuario = User::findOrFail($id);
        $solicitante = $request->user();

        // 🛡️ OWASP A01 (Broken Access Control): un admin nunca debe poder
        // auto-eliminarse (podría dejar la plataforma sin ningún admin activo)
        // ni eliminar a otro admin (evita que una cuenta admin comprometida
        // borre a las demás para cubrir sus huellas). Se revisa la
        // auto-eliminación primero para dar un mensaje más específico que el
        // genérico de "cuenta de admin protegida".
        if ($solicitante->id === $usuario->id) {
            app(AuditoriaService::class)->registrar('AUDITORIA_SEGURIDAD', 'Intento no autorizado de eliminación de cuenta admin', [
                'attempted_by' => $solicitante->id,
                'target_user'  => $usuario->id,
                'motivo'       => 'auto_eliminacion',
            ], 'WARN');

            return response()->json([
                'message' => 'No puedes eliminar tu propia cuenta de administrador.'
            ], 403);
        }

        if ($usuario->rol === 'admin') {
            app(AuditoriaService::class)->registrar('AUDITORIA_SEGURIDAD', 'Intento no autorizado de eliminación de cuenta admin', [
                'attempted_by' => $solicitante->id,
                'target_user'  => $usuario->id,
                'motivo'       => 'cuenta_admin_protegida',
            ], 'WARN');

            return response()->json([
                'message' => 'Las cuentas de administrador son protegidas y no pueden ser eliminadas.'
            ], 403);
        }

        $usuario->delete(); // Ejecuta Soft Delete automático debido al Trait

        app(AuditoriaService::class)->registrar('AUDITORIA_USUARIO', 'Usuario eliminado', [
            'target_user' => $usuario->id, 'rol' => $usuario->rol,
        ], 'INFO', $solicitante, 'usuario', $usuario->id);

        return response()->json([
            'mensaje' => 'Usuario eliminado lógicamente con éxito.'
        ]);
    }

    // Cambiar/Restablecer contraseña de un usuario
    public function cambiarContrasena(Request $request, $id)
    {
        $request->validate([
            'contrasena' => [
                'required',
                'string',
                'min:8',
                'regex:/[A-Z]/',                  // Al menos una mayúscula
                'regex:/[0-9]/',                  // Al menos un número
                'regex:/[!@#$%^&*(),.?":{}|<>]/', // Al menos un carácter especial
            ],
        ], [
            'contrasena.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'contrasena.regex' => 'La contraseña debe tener al menos una mayúscula, un número y un carácter especial.'
        ]);

        $usuario = User::findOrFail($id);
        $usuario->contrasena = Hash::make($request->contrasena);
        $usuario->save();

        // Nunca se registra la contraseña, solo que el administrador la restableció.
        app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_PASSWORD', 'Contraseña restablecida por un administrador', [
            'target_user' => $usuario->id,
        ], 'WARN', $request->user(), 'usuario', $usuario->id);

        return response()->json([
            'mensaje' => "La contraseña del usuario #{$id} se ha actualizado correctamente."
        ]);
    }
}
