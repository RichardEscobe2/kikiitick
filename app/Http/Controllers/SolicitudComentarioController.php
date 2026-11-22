<?php

namespace App\Http\Controllers;

use App\Models\SolicitudComentario;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use App\Notifications\AclaracionRecibidaNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Hilo formal de aclaraciones sobre una solicitud (A-04): el solicitante y un administrador se escriben mientras
 * la solicitud está ABIERTA, y cada mensaje avisa a la contraparte. Dos juegos de rutas, uno por lado.
 */
class SolicitudComentarioController extends Controller
{
    public function index(Request $request, $id): JsonResponse
    {
        $s = $this->solicitud($request, $id);
        $this->marcarLeidos($s, $this->esAdmin($request));

        return response()->json(['data' => $this->mapear($s), 'abierta' => $s->estaAbierta()]);
    }

    public function store(Request $request, $id): JsonResponse
    {
        $s = $this->solicitud($request, $id);
        if (! $s->estaAbierta()) {
            return response()->json(['message' => 'La solicitud ya está cerrada: no se pueden agregar más aclaraciones.'], 409);
        }
        $cuerpo = trim((string) $request->validate(['cuerpo' => ['required', 'string', 'min:2', 'max:1000']], ['cuerpo.required' => 'Escribe tu mensaje.'])['cuerpo']);

        $esAdmin = $this->esAdmin($request);
        $c = SolicitudComentario::create([
            'solicitud_id' => $s->id, 'usuario_id' => $request->user()->id,
            'rol_autor' => $esAdmin ? SolicitudComentario::AUTOR_ADMIN : SolicitudComentario::AUTOR_SOLICITANTE, 'cuerpo' => $cuerpo,
        ]);

        $extracto = Str::limit($cuerpo, 140);
        if ($esAdmin) {
            $s->usuario?->notify(new AclaracionRecibidaNotification($s->id, 'Un administrador de KikiiTick', $extracto, '/mis-solicitudes/'.$s->id));
        } else {
            Notification::send(User::where('rol', 'admin')->get(), new AclaracionRecibidaNotification($s->id, (string) $request->user()->nombre, $extracto, '/admin/solicitudes/'.$s->id));
        }

        return response()->json(['message' => 'Mensaje enviado.', 'comentario' => $this->formato($c)], 201);
    }

    private function esAdmin(Request $request): bool
    {
        return $request->routeIs('admin.*');
    }

    /** El admin ve cualquiera; el solicitante solo la suya (una ajena es 404). */
    private function solicitud(Request $request, $id): SolicitudOrganizador
    {
        $s = SolicitudOrganizador::find($id);
        abort_unless($s && ($this->esAdmin($request) ? $request->user()->esAdmin() : $s->usuario_id === $request->user()->id), 404, 'Solicitud no encontrada.');

        return $s;
    }

    /** Lo escrito por la contraparte se marca como leído al abrir el hilo. */
    private function marcarLeidos(SolicitudOrganizador $s, bool $esAdmin): void
    {
        $s->comentarios()->whereNull('leido_at')->where('rol_autor', $esAdmin ? SolicitudComentario::AUTOR_SOLICITANTE : SolicitudComentario::AUTOR_ADMIN)->update(['leido_at' => now()]);
    }

    /** @return list<array<string,mixed>> */
    private function mapear(SolicitudOrganizador $s): array
    {
        return $s->comentarios()->with('autor:id,nombre')->get()->map(fn ($c) => $this->formato($c))->values()->all();
    }

    /** @return array<string,mixed> */
    private function formato(SolicitudComentario $c): array
    {
        return [
            'id' => $c->id, 'rol_autor' => $c->rol_autor, 'autor' => $c->rol_autor === SolicitudComentario::AUTOR_ADMIN ? 'KikiiTick' : ($c->autor?->nombre ?? 'Solicitante'),
            'cuerpo' => $c->cuerpo, 'creado_en' => $c->created_at?->toIso8601String(),
        ];
    }
}
