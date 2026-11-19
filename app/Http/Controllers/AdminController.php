<?php

namespace App\Http\Controllers;

use App\Services\AuditoriaService;
use App\Enums\Rol;
use App\Http\Requests\FiltrosUsuariosRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditoriaEvento;
use App\Models\Teatro;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminController extends Controller
{
    /** GET /api/admin/usuarios — paginado, con filtros por rol, estatus de organizador y búsqueda por nombre o correo. */
    public function index(FiltrosUsuariosRequest $request)
    {
        $f = $request->validated();

        $usuarios = User::query()->with('taquilla:id,nombre')
            ->when(! empty($f['rol']), fn ($q) => $q->where('rol', $f['rol']))
            ->when(! empty($f['estatus_organizador']), fn ($q) => $q->where('estatus_organizador', $f['estatus_organizador']))
            ->when(! empty($f['q']), function ($q) use ($f) {
                $like = '%' . addcslashes($f['q'], '\\%_') . '%';
                $q->where(fn ($w) => $w->where('nombre', 'like', $like)->orWhere('correo', 'like', $like));
            })
            ->orderByDesc('id')
            ->paginate($f['per_page'] ?? 25)->withQueryString();

        return UserResource::collection($usuarios);
    }

    /** GET /api/admin/usuarios/resumen — contadores de las tarjetas del panel. */
    public function resumen()
    {
        $porRol = User::query()->selectRaw('rol, COUNT(*) total')->groupBy('rol')->pluck('total', 'rol');
        $organizadores = User::query()->where('rol', Rol::Organizador->value)
            ->selectRaw('estatus_organizador, COUNT(*) total')->groupBy('estatus_organizador')->pluck('total', 'estatus_organizador');

        return response()->json([
            'total' => (int) $porRol->sum(),
            'por_rol' => collect(Rol::values())->mapWithKeys(fn ($r) => [$r => (int) ($porRol[$r] ?? 0)]),
            'organizadores' => collect(['ninguno', 'pendiente', 'aprobado', 'rechazado'])->mapWithKeys(fn ($e) => [$e => (int) ($organizadores[$e] ?? 0)]),
            'recintos_activos' => Teatro::count(),
            'eventos_auditoria_hoy' => AuditoriaEvento::where('ocurrido_en', '>=', now()->startOfDay())->count(),
        ]);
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
