<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Generación matricial del plano físico de un recinto. Es PURO (sin base de datos): a
 * partir de los parámetros del asistente de creación devuelve la cuadrícula completa con
 * el escenario y los pasillos ya materializados como celdas, de modo que el editor visual
 * abre exactamente lo que el organizador configuró.
 *
 * Tipos de celda: 'asiento' | 'pasillo' | 'escenario' | 'vacio'. Nunca hay zonas aquí:
 * las zonas y tarifas pertenecen a cada evento.
 *
 * Geometría
 *  - frontal: una fila de escenario arriba (mitad central del ancho) y debajo `filas` filas
 *    de asientos. Rejilla: (filas + 1) × columnas.
 *  - centro (arena 360°): rejilla filas × columnas con un bloque de escenario de ⌊filas/3⌋ ×
 *    ⌊asientosPorFila/3⌋ centrado; el escenario REEMPLAZA butacas, así que el total de
 *    asientos nunca supera filas × asientosPorFila (el aforo configurado).
 *  - columnas = asientosPorFila + nº de pasillos; `pasillos` son posiciones 1-based de
 *    columna (mismo significado que el antiguo teatros.pasillos_slots).
 */
class LayoutGeneratorService
{
    public const MAX_FILAS_ASIENTOS = 26;   // rótulos A–Z
    public const MAX_COLUMNAS = 40;

    /**
     * @param array<int,int> $pasillos posiciones de columna (1-based) que son pasillo
     * @return array{filas:int, columnas:int, tipo_escenario:string, celdas:array<int,array{fila:int,columna:int,tipo:string}>}
     */
    public function generar(string $tipoEscenario, int $filas, int $asientosPorFila, array $pasillos = []): array
    {
        if (! in_array($tipoEscenario, ['frontal', 'centro'], true)) {
            throw new InvalidArgumentException("Tipo de escenario no soportado: {$tipoEscenario}.");
        }
        if ($filas < 1 || $filas > self::MAX_FILAS_ASIENTOS) {
            throw new InvalidArgumentException('Las filas deben estar entre 1 y ' . self::MAX_FILAS_ASIENTOS . '.');
        }
        if ($asientosPorFila < 1) {
            throw new InvalidArgumentException('Debe haber al menos 1 asiento por fila.');
        }
        if ($tipoEscenario === 'centro' && ($filas < 3 || $asientosPorFila < 3)) {
            throw new InvalidArgumentException('La arena 360° requiere al menos 3 filas y 3 asientos por fila.');
        }

        $pasillos = array_values(array_unique(array_map('intval', $pasillos)));
        sort($pasillos);
        $columnas = $asientosPorFila + count($pasillos);

        if ($columnas > self::MAX_COLUMNAS) {
            throw new InvalidArgumentException('El plano no puede tener más de ' . self::MAX_COLUMNAS . ' columnas (asientos + pasillos).');
        }
        foreach ($pasillos as $slot) {
            if ($slot < 1 || $slot > $columnas) {
                throw new InvalidArgumentException("La posición de pasillo {$slot} está fuera del plano (1–{$columnas}).");
            }
        }

        $esPasillo = array_flip(array_map(fn ($s) => $s - 1, $pasillos)); // columna 0-based

        return $tipoEscenario === 'frontal'
            ? $this->frontal($filas, $columnas, $esPasillo)
            : $this->arena($filas, $asientosPorFila, $columnas, $esPasillo);
    }

    private function frontal(int $filas, int $columnas, array $esPasillo): array
    {
        $celdas = [];
        $ini = intdiv($columnas, 4);
        $fin = $columnas - $ini; // exclusivo

        for ($c = 0; $c < $columnas; $c++) {
            $celdas[] = ['fila' => 0, 'columna' => $c, 'tipo' => ($c >= $ini && $c < $fin) ? 'escenario' : 'vacio'];
        }
        for ($f = 1; $f <= $filas; $f++) {
            for ($c = 0; $c < $columnas; $c++) {
                $celdas[] = ['fila' => $f, 'columna' => $c, 'tipo' => isset($esPasillo[$c]) ? 'pasillo' : 'asiento'];
            }
        }

        return ['filas' => $filas + 1, 'columnas' => $columnas, 'tipo_escenario' => 'frontal', 'celdas' => $celdas];
    }

    private function arena(int $filas, int $asientosPorFila, int $columnas, array $esPasillo): array
    {
        $alto = max(1, intdiv($filas, 3));
        $ancho = max(1, intdiv($asientosPorFila, 3));
        $top = intdiv($filas - $alto, 2);
        $left = intdiv($columnas - $ancho, 2);

        $celdas = [];
        for ($f = 0; $f < $filas; $f++) {
            for ($c = 0; $c < $columnas; $c++) {
                $enEscenario = $f >= $top && $f < $top + $alto && $c >= $left && $c < $left + $ancho;
                $tipo = $enEscenario ? 'escenario' : (isset($esPasillo[$c]) ? 'pasillo' : 'asiento');
                $celdas[] = ['fila' => $f, 'columna' => $c, 'tipo' => $tipo];
            }
        }

        return ['filas' => $filas, 'columnas' => $columnas, 'tipo_escenario' => 'centro', 'celdas' => $celdas];
    }
}
