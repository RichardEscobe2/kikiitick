<?php

namespace App\Console\Commands;

use App\Services\ArchivosPrivadosService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ArchivosHuerfanos extends Command
{
    protected $signature = 'kikiitick:archivos-huerfanos
        {--depurar : Borra los huérfanos (sin esta opción solo informa)}
        {--confirmar : Obligatorio junto con --depurar}
        {--horas=24 : Margen: no se tocan archivos más recientes}';

    protected $description = 'Informa (y opcionalmente borra) los archivos privados de solicitudes que ningún registro referencia.';

    public function handle(ArchivosPrivadosService $archivos): int
    {
        $horas = max(1, (int) $this->option('horas'));
        $i = $archivos->inventario($horas);

        $this->table(['Concepto', 'Archivos'], [
            ['En disco (solicitudes/)', count($i['archivos'])],
            ['Referenciados por la base', count($i['referencias'])],
            ['Huérfanos', count($i['huerfanos'])],
            ["Sin registro pero con menos de {$horas} h", count($i['recientes'])],
            ['Referenciados que faltan en disco', count($i['faltantes'])],
            ['Fuera de solicitudes/ (no se tocan)', count($i['ajenos'])],
        ]);
        foreach ($i['huerfanos'] as $ruta) {
            $this->line("  huérfano: {$ruta}");
        }

        if ($this->option('depurar')) {
            if (! $this->option('confirmar')) {
                $this->error('Para borrar añade --confirmar. No se borró nada.');

                return self::FAILURE;
            }
            try {
                $this->info('Borrados: '.$archivos->depurar($horas).'.');
            } catch (RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        if ($i['huerfanos'] || $i['faltantes']) {
            Log::warning('Archivos privados descuadrados.', ['huerfanos' => count($i['huerfanos']), 'faltantes' => count($i['faltantes'])]);
        }

        return $i['faltantes'] ? self::FAILURE : self::SUCCESS;
    }
}
