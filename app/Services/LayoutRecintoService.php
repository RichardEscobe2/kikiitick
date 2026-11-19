<?php

namespace App\Services;

use App\Exceptions\LayoutInmutableException;
use App\Exceptions\LayoutInvalidoException;
use App\Models\Asiento;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\LayoutRecinto;
use App\Models\Teatro;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ciclo de vida del plano físico de un recinto (capa FÍSICA del modelo):
 *
 *   borrador ──publicar──▶ publicado (activo) ──(nueva versión publicada)──▶ archivado
 *
 * Un layout se edita EN SITIO solo mientras ningún evento lo use; en cuanto un evento lo fija
 * es inmutable y los cambios se hacen sobre una versión nueva (clonar → editar → publicar).
 * Así editar el recinto jamás destruye el inventario ni el histórico de eventos pasados.
 *
 * El layout no contiene zonas ni precios: eso es configuración comercial de cada evento.
 */
class LayoutRecintoService
{
    public const MAX_FILAS_GRID = 40;
    public const MAX_COLUMNAS = LayoutGeneratorService::MAX_COLUMNAS;

    public function __construct(private readonly LayoutGeneratorService $generador)
    {
    }

    // ── Creación ─────────────────────────────────────────────────────────────────

    /**
     * Primer layout de un recinto recién creado, a partir de los datos del asistente. Nace publicado y
     * activo. $params = ['tipo' => 'frontal'|'centro', 'filas' => int, 'asientos_por_fila' => int,
     * 'pasillos' => int[]]. Si el resultado superara el aforo se reduce lo mínimo para que quepa.
     *
     * @param bool $degradarSiNoCabe flujos automáticos (registro/aprobación): una arena que no cabe en
     *             el aforo se degrada a escenario frontal en vez de fallar.
     * @throws InvalidArgumentException
     */
    public function crearInicial(Teatro $teatro, array $params, bool $degradarSiNoCabe = false): LayoutRecinto
    {
        $tipo = ($params['tipo'] ?? 'frontal') === 'centro' ? 'centro' : 'frontal';
        $filas = max(1, (int) ($params['filas'] ?? 10));
        $porFila = max(1, (int) ($params['asientos_por_fila'] ?? 16));
        $pasillos = $params['pasillos'] ?? [];
        $aforo = (int) $teatro->capacidad_total;

        try {
            $generado = $this->generarAjustandoAforo($tipo, $filas, $porFila, $pasillos, $aforo);
        } catch (InvalidArgumentException $e) {
            if (! $degradarSiNoCabe || $tipo !== 'centro') {
                throw $e;
            }
            $generado = $this->generarAjustandoAforo('frontal', $filas, $porFila, $pasillos, $aforo);
        }

        return DB::transaction(function () use ($teatro, $generado) {
            $layout = $this->persistirNuevo($teatro, $generado, 'publicado');
            $layout->update(['publicado_at' => now()]);
            $teatro->update(['layout_activo_id' => $layout->id]);

            return $layout;
        });
    }

    /**
     * Primer layout de un recinto a partir de un plano ya dibujado (celdas explícitas): lo valida contra el
     * aforo del recinto, nace publicado y queda como plano activo.
     *
     * @param array<int,array{fila:int,columna:int,tipo:string}> $celdas
     * @throws LayoutInvalidoException
     */
    public function crearInicialDesdeCeldas(Teatro $teatro, int $filas, int $columnas, string $tipoEscenario, array $celdas): LayoutRecinto
    {
        $this->lanzarSiInvalido($teatro, $filas, $columnas, $tipoEscenario, $celdas);

        return DB::transaction(function () use ($teatro, $filas, $columnas, $tipoEscenario, $celdas) {
            $layout = $this->persistirNuevo($teatro, [
                'filas' => $filas, 'columnas' => $columnas, 'tipo_escenario' => $tipoEscenario, 'celdas' => $celdas,
            ], 'publicado');
            $layout->update(['publicado_at' => now()]);
            $teatro->update(['layout_activo_id' => $layout->id]);

            return $layout;
        });
    }

    /** Nueva versión en borrador generada desde parámetros. @throws InvalidArgumentException|LayoutInvalidoException */
    public function crearBorradorGenerado(Teatro $teatro, string $tipo, int $filas, int $asientosPorFila, array $pasillos): LayoutRecinto
    {
        $generado = $this->generador->generar($tipo, $filas, $asientosPorFila, $pasillos);
        $this->lanzarSiInvalido($teatro, $generado['filas'], $generado['columnas'], $generado['tipo_escenario'], $generado['celdas']);

        return DB::transaction(fn () => $this->persistirNuevo($teatro, $generado, 'borrador'));
    }

    /** Nueva versión en borrador copiando la geometría de otra versión del mismo recinto. */
    public function clonar(LayoutRecinto $origen): LayoutRecinto
    {
        $teatro = Teatro::findOrFail($origen->teatro_id);
        $celdas = $this->celdasDe($origen);

        return DB::transaction(fn () => $this->persistirNuevo($teatro, [
            'filas' => $origen->filas, 'columnas' => $origen->columnas,
            'tipo_escenario' => $origen->tipo_escenario, 'celdas' => $celdas,
        ], 'borrador'));
    }

    // ── Edición / publicación ────────────────────────────────────────────────────

    /**
     * @param array<int,array{fila:int,columna:int,tipo:string}> $celdas
     * @throws LayoutInmutableException|LayoutInvalidoException
     */
    public function actualizar(LayoutRecinto $layout, int $filas, int $columnas, string $tipoEscenario, array $celdas): LayoutRecinto
    {
        return DB::transaction(function () use ($layout, $filas, $columnas, $tipoEscenario, $celdas) {
            $layout = LayoutRecinto::whereKey($layout->id)->lockForUpdate()->firstOrFail();

            if (! $this->esEditable($layout)) {
                throw new LayoutInmutableException(
                    'Este layout ya lo usan eventos (o está archivado) y no se puede modificar. Crea una nueva versión a partir de él.'
                );
            }

            $teatro = Teatro::findOrFail($layout->teatro_id);
            $this->lanzarSiInvalido($teatro, $filas, $columnas, $tipoEscenario, $celdas);

            Asiento::where('layout_id', $layout->id)->delete();
            $layout->update(['filas' => $filas, 'columnas' => $columnas, 'tipo_escenario' => $tipoEscenario]);
            $this->insertarCeldas($layout, $celdas);

            return $layout->fresh();
        });
    }

    /** @throws LayoutInmutableException|LayoutInvalidoException */
    public function publicar(LayoutRecinto $layout): LayoutRecinto
    {
        return DB::transaction(function () use ($layout) {
            $layout = LayoutRecinto::whereKey($layout->id)->lockForUpdate()->firstOrFail();

            if ($layout->estado !== 'borrador') {
                throw new LayoutInmutableException('Solo se puede publicar un layout en borrador.');
            }

            $teatro = Teatro::findOrFail($layout->teatro_id);
            $this->lanzarSiInvalido($teatro, $layout->filas, $layout->columnas, $layout->tipo_escenario, $this->celdasDe($layout));

            if ($teatro->layout_activo_id && $teatro->layout_activo_id !== $layout->id) {
                LayoutRecinto::whereKey($teatro->layout_activo_id)->update(['estado' => 'archivado']);
            }

            $layout->update(['estado' => 'publicado', 'publicado_at' => now()]);
            $teatro->update(['layout_activo_id' => $layout->id]);

            return $layout->fresh();
        });
    }

    // ── Consultas de estado ──────────────────────────────────────────────────────

    /** ¿Algún evento depende de las celdas de este layout? (lo fija, o tiene inventario sobre sus butacas). */
    public function estaCongelado(LayoutRecinto $layout): bool
    {
        if (Evento::where('layout_id', $layout->id)->exists()) {
            return true;
        }

        return AsientoEvento::whereIn('asiento_id', Asiento::where('layout_id', $layout->id)->select('id'))->exists();
    }

    public function esEditable(LayoutRecinto $layout): bool
    {
        return $layout->estado !== 'archivado' && ! $this->estaCongelado($layout);
    }

    // ── Validación ───────────────────────────────────────────────────────────────

    /** @return array<int,string> */
    public function validar(Teatro $teatro, int $filas, int $columnas, string $tipoEscenario, array $celdas): array
    {
        $errores = [];

        if (! in_array($tipoEscenario, ['frontal', 'centro'], true)) {
            return ['El tipo de escenario no es válido.'];
        }
        if ($filas < 1 || $filas > self::MAX_FILAS_GRID || $columnas < 1 || $columnas > self::MAX_COLUMNAS) {
            return ['Las dimensiones del plano están fuera de rango (máx. ' . self::MAX_FILAS_GRID . ' filas × ' . self::MAX_COLUMNAS . ' columnas).'];
        }

        $vistas = [];
        foreach ($celdas as $c) {
            if (! isset($c['fila'], $c['columna'], $c['tipo']) || ! in_array($c['tipo'], ['asiento', 'pasillo', 'escenario', 'vacio'], true)) {
                return ['Hay celdas con datos inválidos.'];
            }
            if ($c['fila'] < 0 || $c['fila'] >= $filas || $c['columna'] < 0 || $c['columna'] >= $columnas) {
                return ['Hay celdas fuera de las dimensiones del plano.'];
            }
            $vistas[$c['fila'] . ':' . $c['columna']] = true;
        }
        if (count($celdas) !== $filas * $columnas || count($vistas) !== count($celdas)) {
            return ['El plano debe traer exactamente una celda por posición (sin faltantes ni duplicadas).'];
        }

        $tipos = array_count_values(array_column($celdas, 'tipo'));
        $asientos = $tipos['asiento'] ?? 0;

        if (($tipos['escenario'] ?? 0) < 1) {
            $errores[] = 'Debes pintar al menos una celda de escenario.';
        }
        if ($asientos < 1) {
            $errores[] = 'Debes pintar al menos un asiento.';
        }
        if ($asientos > (int) $teatro->capacidad_total) {
            $errores[] = "El plano tiene {$asientos} asientos y supera el aforo máximo del recinto ({$teatro->capacidad_total}).";
        }

        $filasConAsientos = count(array_unique(array_column(array_filter($celdas, fn ($c) => $c['tipo'] === 'asiento'), 'fila')));
        if ($filasConAsientos > LayoutGeneratorService::MAX_FILAS_ASIENTOS) {
            $errores[] = 'Solo se pueden rotular hasta ' . LayoutGeneratorService::MAX_FILAS_ASIENTOS . ' filas con asientos (A–Z).';
        }

        return $errores;
    }

    private function lanzarSiInvalido(Teatro $teatro, int $filas, int $columnas, string $tipo, array $celdas): void
    {
        $errores = $this->validar($teatro, $filas, $columnas, $tipo, $celdas);
        if ($errores) {
            throw new LayoutInvalidoException($errores);
        }
    }

    // ── Persistencia ─────────────────────────────────────────────────────────────

    private function persistirNuevo(Teatro $teatro, array $generado, string $estado): LayoutRecinto
    {
        $layout = LayoutRecinto::create([
            'teatro_id'      => $teatro->id,
            'version'        => (int) LayoutRecinto::where('teatro_id', $teatro->id)->max('version') + 1,
            'filas'          => $generado['filas'],
            'columnas'       => $generado['columnas'],
            'tipo_escenario' => $generado['tipo_escenario'],
            'estado'         => $estado,
        ]);
        $this->insertarCeldas($layout, $generado['celdas']);

        return $layout;
    }

    /**
     * Cada celda = una fila de `asientos`. Las filas con al menos un asiento reciben rótulo A, B, C…
     * en orden (la fila del escenario no consume letra); las demás filas se rotulan '~N' para que
     * (layout, fila, numero) sea único. Numeración consecutiva por fila saltando lo que no es asiento.
     */
    private function insertarCeldas(LayoutRecinto $layout, array $celdas): void
    {
        $porFila = [];
        foreach ($celdas as $c) {
            $porFila[$c['fila']][$c['columna']] = $c['tipo'];
        }
        ksort($porFila);

        $letras = range('A', 'Z');
        $siguiente = 0;
        $now = now();
        $insert = [];

        foreach ($porFila as $f => $columnas) {
            ksort($columnas);
            $tieneAsientos = in_array('asiento', $columnas, true);
            $rotulo = $tieneAsientos ? $letras[$siguiente++] : '~' . ($f + 1);
            $numero = 1;

            foreach ($columnas as $c => $tipo) {
                $esAsiento = $tipo === 'asiento';
                $insert[] = [
                    'layout_id'      => $layout->id,
                    'fila'           => $rotulo,
                    'numero'         => $esAsiento ? $numero : -($c + 1),
                    'codigo'         => $esAsiento ? $rotulo . $numero : strtoupper($tipo),
                    'slot_index'     => $c + 1,
                    'fila_idx'       => $f,
                    'col_idx'        => $c,
                    'tipo'           => $tipo,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
                if ($esAsiento) {
                    $numero++;
                }
            }
        }

        foreach (array_chunk($insert, 500) as $lote) {
            Asiento::insert($lote);
        }
    }

    /** @return array<int,array{fila:int,columna:int,tipo:string}> */
    private function celdasDe(LayoutRecinto $layout): array
    {
        return Asiento::where('layout_id', $layout->id)->orderBy('fila_idx')->orderBy('col_idx')
            ->get(['fila_idx', 'col_idx', 'tipo'])
            ->map(fn ($a) => ['fila' => (int) $a->fila_idx, 'columna' => (int) $a->col_idx, 'tipo' => $a->tipo])
            ->all();
    }

    /**
     * El asistente permite configurar filas × asientos; si el resultado superara el aforo
     * (p. ej. valores por defecto frente a una capacidad pequeña) se reduce lo mínimo para caber.
     */
    private function generarAjustandoAforo(string $tipo, int $filas, int $porFila, array $pasillos, int $aforo): array
    {
        $minFilas = $tipo === 'centro' ? 3 : 1;
        $minPorFila = $tipo === 'centro' ? 3 : 1;

        $generado = $this->generador->generar($tipo, $filas, $porFila, $pasillos);
        while ($this->contarAsientos($generado) > $aforo && $filas > $minFilas) {
            $generado = $this->generador->generar($tipo, --$filas, $porFila, $pasillos);
        }
        while ($this->contarAsientos($generado) > $aforo && $porFila > $minPorFila) {
            $porFila = max($minPorFila, $porFila - max(1, intdiv($this->contarAsientos($generado) - $aforo, max(1, $filas))));
            $pasillos = array_values(array_filter($pasillos, fn ($p) => $p <= $porFila + count($pasillos)));
            $generado = $this->generador->generar($tipo, $filas, $porFila, $pasillos);
        }

        if ($this->contarAsientos($generado) > $aforo) {
            throw new InvalidArgumentException("El aforo ({$aforo}) es demasiado pequeño para generar un plano con escenario.");
        }

        return $generado;
    }

    private function contarAsientos(array $generado): int
    {
        return count(array_filter($generado['celdas'], fn ($c) => $c['tipo'] === 'asiento'));
    }
}
