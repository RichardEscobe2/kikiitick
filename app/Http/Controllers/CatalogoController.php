<?php

namespace App\Http\Controllers;

use App\Enums\CategoriaEvento;
use App\Models\Evento;
use App\Services\AuditoriaService;
use App\Services\CompraService;
use Illuminate\Http\JsonResponse;

/** Catálogos y límites que el frontend necesita para llenar listas y validar antes de enviar. */
class CatalogoController extends Controller
{
    public function index(): JsonResponse
    {
        $lista = fn (array $cat) => collect($cat)->map(fn ($descripcion, $clave) => ['clave' => (string) $clave, 'descripcion' => $descripcion])->values();

        return response()->json([
            'categorias' => array_map(fn (CategoriaEvento $c) => ['valor' => $c->value, 'etiqueta' => $c->etiqueta()], CategoriaEvento::cases()),
            'regimenes_fiscales' => $lista(config('catalogos.regimenes_fiscales')),
            'usos_cfdi' => $lista(config('catalogos.usos_cfdi')),
            'categorias_auditoria' => array_map(fn (string $c) => ['valor' => $c, 'etiqueta' => AuditoriaService::etiqueta($c)], AuditoriaService::claves()),
            'clasificaciones' => Evento::CLASIFICACIONES,
            'metodos_pago_online' => ['tarjeta', 'oxxo'],
            'limites' => [
                'max_boletos_por_orden' => CompraService::MAX_BOLETOS_POR_ORDEN,
                'minutos_reserva' => CompraService::MINUTOS_RESERVA,
            ],
        ]);
    }
}
