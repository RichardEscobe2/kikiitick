<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltrosAuditoriaRequest;
use App\Http\Resources\AuditoriaResource;
use App\Models\AuditoriaEvento;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Visor y exportación de la bitácora (solo admin). Reemplaza al antiguo parser de archivos de log. */
class AdminAuditoriaController extends Controller
{
    private const COLUMNAS_CSV = ['id', 'ocurrido_en', 'nivel', 'categoria', 'accion', 'usuario_id', 'usuario_correo', 'rol', 'ip', 'entidad_tipo', 'entidad_id', 'contexto'];

    public function index(FiltrosAuditoriaRequest $request)
    {
        $f = $request->validated();

        return AuditoriaResource::collection(
            AuditoriaEvento::with('usuario:id,nombre,correo')->filtrar($f)
                ->orderByDesc('ocurrido_en')->orderByDesc('id')
                ->paginate($f['per_page'] ?? 25)->withQueryString()
        );
    }

    public function exportar(FiltrosAuditoriaRequest $request): StreamedResponse
    {
        $f = $request->validated();

        return response()->streamDownload(function () use ($f) {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNAS_CSV);
            AuditoriaEvento::with('usuario:id,correo')->filtrar($f)->orderByDesc('ocurrido_en')->orderByDesc('id')
                ->lazyById(500)->each(function (AuditoriaEvento $e) use ($out) {
                    fputcsv($out, array_map([$this, 'celda'], [
                        $e->id, $e->ocurrido_en->toIso8601String(), $e->nivel, $e->categoria, $e->accion, $e->usuario_id,
                        $e->usuario?->correo, $e->rol, $e->ip, $e->entidad_tipo, $e->entidad_id,
                        $e->contexto ? json_encode($e->contexto, JSON_UNESCAPED_UNICODE) : '',
                    ]));
                });
            fclose($out);
        }, 'auditoria.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutraliza inyección de fórmulas en Excel/Sheets: una celda que empieza con = + - @ se antepone con comilla. */
    private function celda(mixed $v): string
    {
        $v = (string) ($v ?? '');

        return $v !== '' && str_contains('=+-@', $v[0]) ? "'" . $v : $v;
    }
}
