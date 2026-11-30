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
            'bancos' => $lista(config('catalogos.bancos')),
            // RN-21 / RN-22: una sola definición de las reglas del cotizador (el cliente no repite los números).
            'reglas' => [
                'comision_defecto' => (float) config('kikitick.comision_defecto'),
                'comision_maxima' => (float) config('kikitick.comision_maxima'),
                'contrato_meses_defecto' => (int) config('kikitick.contrato_meses_defecto'),
                'contrato_meses_maximo' => (int) config('kikitick.contrato_meses_maximo'),
                'terminos_version' => (string) config('kikitick.terminos_version'),
                'pago' => config('kikitick.pago'),
            ],
            // Contacto público del aviso de privacidad (vacío mientras no se configure).
            'privacidad' => config('kikitick.privacidad'),
            'limites' => [
                'max_boletos_por_orden' => CompraService::MAX_BOLETOS_POR_ORDEN,
                'minutos_reserva' => CompraService::MINUTOS_RESERVA,
            ],
        ]);
    }
}
