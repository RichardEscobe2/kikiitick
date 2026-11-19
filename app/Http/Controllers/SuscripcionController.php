<?php

namespace App\Http\Controllers;

use App\Http\Resources\SuscripcionResource;
use App\Services\SuscripcionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuscripcionController extends Controller
{
    /** GET /api/suscripcion — suscripción vigente del organizador (data = null si no tiene). */
    public function show(Request $request, SuscripcionService $suscripciones): JsonResponse
    {
        $s = $suscripciones->vigenteDe($request->user()) ?? $suscripciones->ultimaDe($request->user());

        return response()->json(['data' => $s ? SuscripcionResource::make($s->load('recintos:id,nombre,suscripcion_id'))->resolve() : null]);
    }
}
