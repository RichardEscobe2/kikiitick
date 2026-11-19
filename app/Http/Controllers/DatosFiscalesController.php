<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDatosFiscalesRequest;
use App\Models\DatosFiscales;
use App\Services\AuditoriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Datos para solicitar factura: uno por usuario, solo accesible por su dueño. */
class DatosFiscalesController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->formato(DatosFiscales::where('usuario_id', $request->user()->id)->first())]);
    }

    public function update(UpdateDatosFiscalesRequest $request, AuditoriaService $auditoria): JsonResponse
    {
        $usuario = $request->user();
        $datos = DatosFiscales::updateOrCreate(['usuario_id' => $usuario->id], $request->validated());

        // El RFC no se escribe en la bitácora: solo qué campos cambió el usuario.
        $auditoria->registrar('AUDITORIA_PERFIL', 'Datos fiscales actualizados', ['campos' => array_keys($request->validated())], 'INFO', $usuario, 'datos_fiscales', $datos->id);

        return response()->json(['message' => 'Datos fiscales guardados.', 'data' => $this->formato($datos)]);
    }

    private function formato(?DatosFiscales $d): ?array
    {
        return $d ? $d->only(['rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal', 'uso_cfdi', 'correo_facturacion']) : null;
    }
}
