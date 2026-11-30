<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\Negocio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Evento tal como lo ve el público (cartelera y ficha): lista blanca de campos.
 * Nunca expone la comisión pactada, el plano, el estatus interno ni fechas de auditoría.
 * Recibe una fila del query builder (stdClass) con los alias `teatro_*`, `precio_*` y `butacas_*`.
 *
 * @mixin \stdClass
 */
final class EventoPublicoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'titulo' => $this->titulo,
            'subtitulo' => $this->subtitulo,
            'descripcion' => $this->descripcion,
            'categoria' => $this->categoria,
            'clasificacion' => $this->clasificacion,
            'imagen_url' => $this->imagen_url,
            'fecha_hora' => Negocio::isoDePared($this->fecha_hora),
            'apertura_puertas_minutos' => $this->apertura_puertas_minutos !== null ? (int) $this->apertura_puertas_minutos : null,
            'duracion_minutos' => $this->duracion_minutos !== null ? (int) $this->duracion_minutos : null,
            'max_boletos_por_orden' => (int) ($this->max_boletos_por_orden ?: 7),
            'teatro_id' => (int) $this->teatro_id,
            'teatro_nombre' => $this->teatro_nombre,
            'teatro_ubicacion' => $this->teatro_ubicacion,
            'teatro_ciudad' => $this->teatro_ciudad,
            'precio_desde' => $this->precio_desde !== null ? (float) $this->precio_desde : null,
            'precio_hasta' => $this->precio_hasta !== null ? (float) $this->precio_hasta : null,
            'butacas_totales' => (int) $this->butacas_totales,
            'butacas_disponibles' => (int) $this->butacas_disponibles,
        ];
    }
}
