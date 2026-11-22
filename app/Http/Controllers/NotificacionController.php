<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Campana de la plataforma (RF-25): el usuario solo ve y marca SUS notificaciones. */
class NotificacionController extends Controller
{
    private const POR_PAGINA = 15;

    public function index(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $pagina = $usuario->notifications()->paginate(self::POR_PAGINA);

        return response()->json([
            'data' => $pagina->getCollection()->map(fn ($n) => [
                'id' => $n->id,
                'tipo' => $n->data['tipo'] ?? null,
                'titulo' => $n->data['titulo'] ?? '',
                'mensaje' => $n->data['mensaje'] ?? '',
                'url' => $n->data['url'] ?? null,
                'leida' => $n->read_at !== null,
                'creada_en' => $n->created_at?->toIso8601String(),
            ])->values(),
            'no_leidas' => $usuario->unreadNotifications()->count(),
            'pagina' => $pagina->currentPage(),
            'ultima_pagina' => $pagina->lastPage(),
        ]);
    }

    public function leida(Request $request, string $id): JsonResponse
    {
        $n = $request->user()->notifications()->whereKey($id)->first();
        abort_unless($n, 404, 'Notificación no encontrada.');
        $n->markAsRead();

        return response()->json(['no_leidas' => $request->user()->unreadNotifications()->count()]);
    }

    public function leerTodas(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['no_leidas' => 0]);
    }
}
