<?php

namespace App\Http\Controllers;

use App\Services\PosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosController extends Controller
{
    /** GET /api/pos/contexto — taquilla del cajero y eventos que puede vender. */
    public function contexto(Request $request, PosService $pos): JsonResponse
    {
        $c = $pos->contexto($request->user());

        return response()->json(['taquilla' => $c['taquilla'], 'organizador_id' => $c['organizador_id'], 'eventos' => $c['eventos']]);
    }
}
