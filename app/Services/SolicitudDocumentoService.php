<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EstatusDocumento;
use App\Enums\TipoDocumento;
use App\Exceptions\SolicitudOrganizadorException;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use App\Notifications\DocumentoRechazadoNotification;
use App\Notifications\DocumentoResubidoNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/** Expediente documental: un archivo vigente por tipo; subir otro lo reemplaza y borra el anterior. */
class SolicitudDocumentoService
{
    /** Tipos que el propio solicitante puede subir (el contrato lo sube el administrador). */
    public const TIPOS_SOLICITANTE = [
        TipoDocumento::ConstanciaFiscal, TipoDocumento::IdentificacionOficial,
        TipoDocumento::ActaConstitutiva, TipoDocumento::ComprobantePago,
    ];

    /** Nombre en lenguaje natural de cada tipo (avisos y correos). */
    public const ETIQUETAS = [
        'constancia_fiscal' => 'constancia de situación fiscal', 'identificacion_oficial' => 'identificación oficial',
        'acta_constitutiva' => 'acta constitutiva', 'comprobante_pago' => 'comprobante de pago', 'firma_digital' => 'firma digital', 'contrato' => 'contrato',
    ];

    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function guardar(SolicitudOrganizador $solicitud, TipoDocumento $tipo, UploadedFile $archivo, User $subidoPor): SolicitudDocumento
    {
        $disco = 'local';
        $ruta = $archivo->store("solicitudes/{$solicitud->id}", $disco);

        $anterior = null;
        $porAdmin = $subidoPor->esAdmin();
        try {
            $documento = DB::transaction(function () use ($solicitud, $tipo, $archivo, $subidoPor, $disco, $ruta, $porAdmin, &$anterior) {
                $anterior = SolicitudDocumento::where('solicitud_id', $solicitud->id)->where('tipo', $tipo->value)->lockForUpdate()->first();
                // Un documento ya verificado no se reemplaza (lo corrige el administrador, no el solicitante).
                if ($anterior && ! $porAdmin && $anterior->estaVerificado()) {
                    throw new SolicitudOrganizadorException('Este documento ya fue verificado y no se puede reemplazar.', 422, ['archivo' => ['Este documento ya fue verificado y no se puede reemplazar.']]);
                }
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

        $documento = $documento->fresh(); // trae los valores por defecto de la BD (estatus `pendiente`)

        // Reemplazo de un documento devuelto o pendiente: se avisa a los administradores (solo en la campana).
        if ($anterior && ! $porAdmin) {
            Notification::send(User::where('rol', 'admin')->get(), new DocumentoResubidoNotification($solicitud->id, (string) $subidoPor->nombre, self::ETIQUETAS[$tipo->value] ?? $tipo->value));
        }

        return $documento;
    }

    /**
     * A-01 · El admin devuelve un documento con un motivo; el solicitante recibe correo y aviso en la plataforma y puede
     * volver a subirlo. Solo en solicitudes abiertas y solo documentos que sube el solicitante (el contrato no se rechaza).
     *
     * @throws SolicitudOrganizadorException
     */
    public function rechazar(SolicitudDocumento $documento, User $admin, string $motivo): SolicitudDocumento
    {
        $solicitud = $documento->solicitud;
        if (! $solicitud->estaAbierta()) {
            throw new SolicitudOrganizadorException('La solicitud ya está cerrada: no se pueden revisar sus documentos.', 409);
        }
        $rechazables = array_map(fn (TipoDocumento $t) => $t->value, [...self::TIPOS_SOLICITANTE, TipoDocumento::FirmaDigital]);
        if (! in_array($documento->tipo, $rechazables, true)) {
            throw new SolicitudOrganizadorException('Este documento no se puede rechazar.', 422);
        }

        $documento->update([
            'estatus' => EstatusDocumento::Rechazado->value, 'motivo_rechazo' => $motivo, 'verificado_at' => null,
            'revisado_por' => $admin->id, 'revisado_at' => now(),
        ]);
        $this->auditoria->registrar('AUDITORIA_SOLICITUD', 'Documento rechazado', [
            'solicitud_id' => $documento->solicitud_id, 'tipo' => $documento->tipo, 'motivo' => $motivo,
        ], 'INFO', $admin, 'solicitud', $documento->solicitud_id);

        $solicitud->usuario?->notify(new DocumentoRechazadoNotification($solicitud->id, self::ETIQUETAS[$documento->tipo] ?? $documento->tipo, $motivo));

        return $documento->fresh();
    }

    public function verificar(SolicitudDocumento $documento, User $admin): SolicitudDocumento
    {
        $documento->update([
            'estatus' => EstatusDocumento::Verificado->value, 'motivo_rechazo' => null,
            'verificado_at' => now(), 'revisado_por' => $admin->id, 'revisado_at' => now(),
        ]);
        $this->auditoria->registrar('AUDITORIA_SOLICITUD', 'Documento verificado', [
            'solicitud_id' => $documento->solicitud_id, 'tipo' => $documento->tipo,
        ], 'INFO', $admin, 'solicitud', $documento->solicitud_id);

        return $documento->fresh();
    }
}
