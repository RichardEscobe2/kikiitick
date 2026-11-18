<?php

namespace Tests\Unit;

use App\Services\LayoutGeneratorService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Generación matricial real del recinto (sin base de datos): el escenario y los
 * pasillos quedan MATERIALIZADOS como celdas, no como un texto de configuración.
 */
class LayoutGeneratorServiceTest extends TestCase
{
    private function porTipo(array $res): array
    {
        $c = [];
        foreach ($res['celdas'] as $x) {
            $c[$x['tipo']] = ($c[$x['tipo']] ?? 0) + 1;
        }

        return $c;
    }

    private function celda(array $res, int $f, int $c): array
    {
        foreach ($res['celdas'] as $x) {
            if ($x['fila'] === $f && $x['columna'] === $c) {
                return $x;
            }
        }
        $this->fail("No existe la celda ($f,$c)");
    }

    public function test_frontal_agrega_fila_de_escenario_arriba_y_asientos_debajo(): void
    {
        $r = (new LayoutGeneratorService())->generar('frontal', 5, 10);

        $this->assertSame([6, 10, 'frontal'], [$r['filas'], $r['columnas'], $r['tipo_escenario']]);
        $this->assertCount(60, $r['celdas']);                       // 6 filas x 10 columnas, sin huecos
        $this->assertSame(50, $this->porTipo($r)['asiento']);       // 5 x 10 asientos
        // Escenario solo en la fila 0, centrado (mitad central del ancho: columnas 2..7).
        $this->assertSame('escenario', $this->celda($r, 0, 2)['tipo']);
        $this->assertSame('escenario', $this->celda($r, 0, 7)['tipo']);
        $this->assertSame('vacio', $this->celda($r, 0, 0)['tipo']);
        $this->assertSame('vacio', $this->celda($r, 0, 9)['tipo']);
        $this->assertSame('asiento', $this->celda($r, 1, 0)['tipo']);
    }

    public function test_frontal_con_pasillos_los_materializa_como_columnas_completas(): void
    {
        // 8 asientos por fila + 2 pasillos (posiciones 1-based 3 y 6) = 10 columnas.
        $r = (new LayoutGeneratorService())->generar('frontal', 3, 8, [3, 6]);

        $this->assertSame(10, $r['columnas']);
        foreach ([1, 2, 3] as $fila) {
            $this->assertSame('pasillo', $this->celda($r, $fila, 2)['tipo']); // slot 3 → col 2
            $this->assertSame('pasillo', $this->celda($r, $fila, 5)['tipo']); // slot 6 → col 5
        }
        $this->assertSame(24, $this->porTipo($r)['asiento']);                 // 3 x 8
        $this->assertSame(6, $this->porTipo($r)['pasillo']);                  // 2 x 3 filas
        $this->assertNotSame('pasillo', $this->celda($r, 0, 2)['tipo']);      // el pasillo no atraviesa el escenario
    }

    public function test_arena_360_coloca_un_bloque_de_escenario_al_centro_con_asientos_alrededor(): void
    {
        // 9 filas x 12 asientos: bloque central de 3 filas x 4 columnas (un tercio por lado).
        $r = (new LayoutGeneratorService())->generar('centro', 9, 12);

        $this->assertSame([9, 12, 'centro'], [$r['filas'], $r['columnas'], $r['tipo_escenario']]);
        $this->assertSame(12, $this->porTipo($r)['escenario']);               // 3 x 4
        $this->assertSame(96, $this->porTipo($r)['asiento']);                 // 108 - 12: el escenario reemplaza butacas

        // Bloque exactamente en filas 3..5 y columnas 4..7.
        foreach ($r['celdas'] as $c) {
            $dentro = $c['fila'] >= 3 && $c['fila'] <= 5 && $c['columna'] >= 4 && $c['columna'] <= 7;
            $this->assertSame($dentro ? 'escenario' : 'asiento', $c['tipo'], "celda ({$c['fila']},{$c['columna']})");
        }
        // Rodeado de asientos por los cuatro lados.
        $this->assertSame('asiento', $this->celda($r, 2, 5)['tipo']);
        $this->assertSame('asiento', $this->celda($r, 6, 5)['tipo']);
        $this->assertSame('asiento', $this->celda($r, 4, 3)['tipo']);
        $this->assertSame('asiento', $this->celda($r, 4, 8)['tipo']);
    }

    public function test_arena_nunca_supera_el_aforo_filas_por_asientos(): void
    {
        foreach ([[3, 3], [5, 7], [10, 20], [26, 30]] as [$f, $p]) {
            $r = (new LayoutGeneratorService())->generar('centro', $f, $p);
            $this->assertLessThanOrEqual($f * $p, $this->porTipo($r)['asiento']);
            $this->assertGreaterThan(0, $this->porTipo($r)['escenario']);
        }
    }

    public function test_arena_con_pasillos_los_aplica_en_filas_con_asientos(): void
    {
        $r = (new LayoutGeneratorService())->generar('centro', 9, 10, [5]); // 11 columnas

        $this->assertSame(11, $r['columnas']);
        $this->assertSame('pasillo', $this->celda($r, 0, 4)['tipo']);       // fila sin escenario: pasillo
        $this->assertNotSame('pasillo', $this->celda($r, 4, 4)['tipo']);    // el escenario manda donde se cruza
    }

    public function test_valida_parametros_fuera_de_rango(): void
    {
        $g = new LayoutGeneratorService();
        foreach ([
            ['frontal', 0, 5], ['frontal', 27, 5], ['frontal', 5, 0], ['frontal', 5, 41],
            ['centro', 2, 10], ['centro', 10, 2], ['circular', 5, 5],
        ] as [$t, $f, $p]) {
            try {
                $g->generar($t, $f, $p);
                $this->fail("Debió rechazar ($t, $f, $p)");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_es_determinista_y_no_deja_celdas_sin_tipo(): void
    {
        $g = new LayoutGeneratorService();
        $a = $g->generar('centro', 8, 14, [4]);
        $this->assertSame($a, $g->generar('centro', 8, 14, [4]));
        foreach ($a['celdas'] as $c) {
            $this->assertContains($c['tipo'], ['asiento', 'pasillo', 'escenario', 'vacio']);
        }
        $this->assertCount($a['filas'] * $a['columnas'], $a['celdas']);
    }
}
