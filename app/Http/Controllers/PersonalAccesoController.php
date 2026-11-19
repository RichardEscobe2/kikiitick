<?php

namespace App\Http\Controllers;

use App\Enums\Rol;
use App\Http\Requests\AltaPersonalAccesoRequest;
use App\Http\Requests\UpdatePersonalAccesoRequest;
use App\Http\Resources\PersonalAccesoResource;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Personal de puerta (rol `acceso`) a cargo de un organizador. "Desactivar" es un soft delete: la cuenta y su
 * historial de validaciones se conservan y no puede iniciar sesión hasta reactivarse.
 */
class PersonalAccesoController extends Controller
{
    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $personal = User::withTrashed()->where('rol', Rol::Acceso->value)
            ->when(! $user->esAdmin(), fn ($q) => $q->where('organizador_padre_id', $user->id))
            ->orderBy('id')->get();

        return response()->json(PersonalAccesoResource::collection($personal)->resolve());
    }

    public function store(AltaPersonalAccesoRequest $request): JsonResponse
    {
        $actor = $request->user();
        $duenoId = $actor->esAdmin() ? (int) $request->validated('organizador_id') : $actor->id;
        $passwordInicial = Str::password(12, symbols: false);

        $persona = User::create([
            'nombre' => $request->validated('nombre'),
            'correo' => $request->validated('correo'),
            'contrasena' => Hash::make($passwordInicial),
            'rol' => Rol::Acceso->value,
            'organizador_padre_id' => $duenoId,
            // Se aprovisiona directo, con credenciales entregadas en persona: no pasa por el OTP del registro público.
            'correo_verificado_at' => now(),
        ]);

        $this->auditoria->registrar('AUDITORIA_TAQUILLA', 'Personal de acceso creado', ['organizador_id' => $duenoId], 'INFO', $actor, 'usuario', $persona->id);

        // La contraseña se muestra UNA vez: no se guarda en claro ni se vuelve a poder consultar.
        return response()->json(PersonalAccesoResource::make($persona)->resolve() + ['password_inicial' => $passwordInicial], 201);
    }

    public function update(UpdatePersonalAccesoRequest $request, $id): JsonResponse
    {
        $persona = $this->persona($request, $id);

        if ($request->has('nombre')) {
            $persona->update(['nombre' => $request->validated('nombre')]);
        }

        if ($request->has('activo')) {
            $activar = $request->boolean('activo');
            if ($activar && $persona->trashed()) {
                $persona->restore();
                $this->auditoria->registrar('AUDITORIA_TAQUILLA', 'Personal de acceso reactivado', [], 'INFO', $request->user(), 'usuario', $persona->id);
            } elseif (! $activar && ! $persona->trashed()) {
                $persona->delete();
                $this->auditoria->registrar('AUDITORIA_TAQUILLA', 'Personal de acceso desactivado', [], 'INFO', $request->user(), 'usuario', $persona->id);
            }
        }

        return response()->json(PersonalAccesoResource::make($persona->fresh() ?? User::withTrashed()->find($persona->id))->resolve());
    }

    public function resetPassword(Request $request, $id): JsonResponse
    {
        $persona = $this->persona($request, $id);
        $nueva = Str::password(12, symbols: false);
        $persona->update(['contrasena' => Hash::make($nueva)]);

        $this->auditoria->registrar('AUDITORIA_AUTH_PASSWORD', 'Contraseña de personal de acceso restablecida', [], 'WARN', $request->user(), 'usuario', $persona->id);

        return response()->json(['id' => $persona->id, 'correo' => $persona->correo, 'password_inicial' => $nueva]);
    }

    /** Solo existe para este endpoint quien es personal de acceso (cajeros y clientes → 404); ajeno → 403 por Policy. */
    private function persona(Request $request, $id): User
    {
        $persona = User::withTrashed()->where('rol', Rol::Acceso->value)->find($id);
        abort_unless($persona, 404, 'Personal de acceso no encontrado.');
        $this->authorize('gestionarPersonalAcceso', $persona);

        return $persona;
    }
}
