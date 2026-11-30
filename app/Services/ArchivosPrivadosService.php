<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CambioExpediente;
use App\Models\SolicitudDocumento;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Higiene del disco privado: compara los archivos de `solicitudes/` con lo que la base referencia.
 *
 * Fuentes de referencia (si se añade otra tabla que guarde archivos privados, debe sumarse aquí):
 * `solicitud_documentos.ruta` y la ruta cifrada de `cambios_expediente.datos`.
 */
class ArchivosPrivadosService
{
    public const DISCO = 'local';

    public const CARPETA = 'solicitudes';

    public function __construct(private readonly AuditoriaService $auditoria) {}

    /**
     * @return array{archivos:list<string>, referencias:list<string>, huerfanos:list<string>, recientes:list<string>, faltantes:list<string>, ajenos:list<string>}
     */
    public function inventario(int $horasDeGracia = 24): array
    {
        $disco = Storage::disk(self::DISCO);
        $todos = array_values(array_filter($disco->allFiles(), fn (string $f) => basename($f) !== '.gitignore'));
        $archivos = array_values(array_filter($todos, fn (string $f) => str_starts_with($f, self::CARPETA.'/')));
        $referencias = $this->referencias();

        $limite = now()->subHours($horasDeGracia)->getTimestamp();
        $sinRegistro = array_values(array_diff($archivos, $referencias));

        return [
            'archivos' => $archivos,
            'referencias' => $referencias,
            // Un archivo recién subido puede estar escrito antes de que exista su fila: se respeta el margen.
            'huerfanos' => array_values(array_filter($sinRegistro, fn (string $f) => $disco->lastModified($f) <= $limite)),
            'recientes' => array_values(array_filter($sinRegistro, fn (string $f) => $disco->lastModified($f) > $limite)),
            'faltantes' => array_values(array_diff($referencias, $todos)),
            'ajenos' => array_values(array_diff($todos, $archivos)),
        ];
    }

    /**
     * Borra los huérfanos y deja constancia (ruta, tamaño y huella) en la auditoría.
     *
     * @return int archivos borrados
     */
    public function depurar(int $horasDeGracia = 24): int
    {
        $inventario = $this->inventario($horasDeGracia);
        // Una base vacía o equivocada haría parecer huérfano todo: no se borra nada.
        if ($inventario['referencias'] === [] && $inventario['archivos'] !== []) {
            throw new RuntimeException('La base no referencia ningún archivo y el disco sí tiene: revisa la conexión antes de depurar.');
        }
        if ($inventario['faltantes'] !== []) {
            throw new RuntimeException('Hay archivos referenciados que no están en disco: no se depura hasta revisarlos.');
        }

        $disco = Storage::disk(self::DISCO);
        $borrados = [];
        foreach ($inventario['huerfanos'] as $ruta) {
            // Se vuelve a comprobar justo antes de borrar.
            if (in_array($ruta, $this->referencias(), true)) {
                continue;
            }
            $detalle = ['ruta' => $ruta, 'bytes' => $disco->size($ruta), 'sha256' => hash('sha256', (string) $disco->get($ruta))];
            if ($disco->delete($ruta)) {
                $borrados[] = $detalle;
            }
        }
        foreach (array_reverse($disco->allDirectories(self::CARPETA)) as $carpeta) {
            if ($disco->allFiles($carpeta) === []) {
                $disco->deleteDirectory($carpeta);
            }
        }

        if ($borrados) {
            $this->auditoria->registrar('AUDITORIA_SEGURIDAD', 'Depuración de archivos privados sin registro', [
                'cantidad' => count($borrados), 'bytes' => array_sum(array_column($borrados, 'bytes')), 'archivos' => $borrados,
            ], 'WARN');
        }

        return count($borrados);
    }

    /** @return list<string> rutas que la base considera suyas; si algo no se puede leer (p. ej. APP_KEY), falla. */
    private function referencias(): array
    {
        $documentos = SolicitudDocumento::query()->where('disco', self::DISCO)->pluck('ruta');
        $cambios = CambioExpediente::query()->where('tipo', 'documento')->get()
            // Un cambio rechazado ya borró su archivo; uno aprobado lo conserva como documento vigente.
            ->reject(fn (CambioExpediente $c) => $c->estatus !== 'en_revision')
            ->map(fn (CambioExpediente $c) => $c->datos['ruta'] ?? null);

        return $documentos->merge($cambios)->filter()->unique()->values()->all();
    }
}
