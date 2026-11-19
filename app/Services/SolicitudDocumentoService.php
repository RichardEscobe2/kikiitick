<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TipoDocumento;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Expediente documental: un archivo vigente por tipo; subir otro lo reemplaza y borra el anterior. */
class SolicitudDocumentoService
{
    /** Tipos que el propio solicitante puede subir (el contrato lo sube el administrador). */
    public const TIPOS_SOLICITANTE = [
        TipoDocumento::ConstanciaFiscal, TipoDocumento::IdentificacionOficial,
        TipoDocumento::ActaConstitutiva, TipoDocumento::ComprobantePago,
    ];

    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function guardar(SolicitudOrganizador $solicitud, TipoDocumento $tipo, UploadedFile $archivo, User $subidoPor): SolicitudDocumento
    {
        $disco = 'local';
        $ruta = $archivo->store("solicitudes/{$solicitud->id}", $disco);

        $anterior = null;
        try {
            $documento = DB::transaction(function () use ($solicitud, $tipo, $archivo, $subidoPor, $disco, $ruta, &$anterior) {
                $anterior = SolicitudDocumento::where('solicitud_id', $solicitud->id)->where('tipo', $tipo->value)->lockForUpdate()->first();
                $anterior?->delete();

                return SolicitudDocumento::create([
                    'solicitud_id' => $solicitud->id, 'tipo' => $tipo->value, 'disco' => $disco, 'ruta' => $ruta,
                    'nombre_original' => $archivo->getClientOriginalName(), 'mime' => $archivo->getClientMimeType(),
                    'tamano_bytes' => $archivo->getSize(), 'subido_por' => $subidoPor->id,
                ]);
            }, attempts: 3);
        } catch (\Throwable $e) {
            // El archivo ya está en disco pero la fila no se guardó: no debe quedar un huérfano sin dueño.
            Storage::disk($disco)->delete($ruta);
            throw $e;
        }

        if ($anterior) {
            Storage::disk($anterior->disco)->delete($anterior->ruta);
        }

        $this->auditoria->registrar('AUDITORIA_SOLICITUD', 'Documento subido', [
            'solicitud_id' => $solicitud->id, 'tipo' => $tipo->value, 'reemplazo' => (bool) $anterior,
        ], 'INFO', $subidoPor, 'solicitud', $solicitud->id);

        return $documento;
    }

    public function verificar(SolicitudDocumento $documento, User $admin): SolicitudDocumento
    {
        $documento->update(['verificado_at' => now()]);
        $this->auditoria->registrar('AUDITORIA_SOLICITUD', 'Documento verificado', [
            'solicitud_id' => $documento->solicitud_id, 'tipo' => $documento->tipo,
        ], 'INFO', $admin, 'solicitud', $documento->solicitud_id);

        return $documento->fresh();
    }
}
