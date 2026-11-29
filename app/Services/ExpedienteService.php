<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TipoDocumento;
use App\Exceptions\SolicitudOrganizadorException;
use App\Models\CambioExpediente;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\User;
use App\Notifications\CambioExpedienteNotification;
use App\Notifications\CambioExpedienteResueltoNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Cambios del organizador sobre su expediente APROBADO. Lo vigente no se toca hasta que un admin aprueba; mientras
 * tanto el cambio está «En revisión» y el organizador sigue operando.
 */
class ExpedienteService
{
    public const CAMPOS_FISCALES = ['razon_social', 'rfc', 'regimen_fiscal', 'domicilio_fiscal', 'codigo_postal_fiscal', 'representante_legal', 'correo_facturacion'];

    public function __construct(private readonly AuditoriaService $auditoria) {}

    /** Solicitud de alta aprobada: es la que guarda el expediente legal del organizador. */
    public function expedienteDe(User $u): ?SolicitudOrganizador
    {
        return SolicitudOrganizador::where('usuario_id', $u->id)->where('estatus', SolicitudOrganizador::APROBADA)
            ->where('tipo_solicitud', 'alta_organizador')->orderByDesc('id')->first();
    }

    public function pedirDocumento(User $u, SolicitudOrganizador $s, TipoDocumento $tipo, UploadedFile $archivo): CambioExpediente
    {
        $this->sinPendiente($s, 'documento', $tipo->value);
        $ruta = $archivo->store("solicitudes/{$s->id}/cambios", 'local');

        return $this->registrar($u, $s, 'documento', $tipo->value, [
            'ruta' => $ruta, 'nombre_original' => $archivo->getClientOriginalName(), 'mime' => $archivo->getClientMimeType(), 'tamano_bytes' => $archivo->getSize(),
        ]);
    }

    /** @param  array<string,mixed>  $datos */
    public function pedirDatosFiscales(User $u, SolicitudOrganizador $s, array $datos): CambioExpediente
    {
        $this->sinPendiente($s, 'fiscales', null);
        $cambios = array_filter(array_intersect_key($datos, array_flip(self::CAMPOS_FISCALES)), fn ($v, $k) => $v !== null && (string) $v !== (string) $s->{$k}, ARRAY_FILTER_USE_BOTH);
        if (! $cambios) {
            throw new SolicitudOrganizadorException('No hay ningún dato distinto del vigente.', 422);
        }

        return $this->registrar($u, $s, 'fiscales', null, $cambios);
    }

    public function resolver(CambioExpediente $c, User $admin, bool $aprobar, ?string $motivo): CambioExpediente
    {
        $archivoViejo = null;
        $c = DB::transaction(function () use ($c, $admin, $aprobar, $motivo, &$archivoViejo) {
            $c = CambioExpediente::whereKey($c->id)->lockForUpdate()->firstOrFail();
            if ($c->estatus !== 'en_revision') {
                throw new SolicitudOrganizadorException('Este cambio ya fue revisado.', 409);
            }
            if ($aprobar && $c->tipo === 'fiscales') {
                $c->solicitud->update($c->datos);
            } elseif ($aprobar) {
                $anterior = SolicitudDocumento::where('solicitud_id', $c->solicitud_id)->where('tipo', $c->documento_tipo)->first();
                $archivoViejo = $anterior?->ruta;
                $anterior?->delete();
                SolicitudDocumento::create($c->datos + [
                    'solicitud_id' => $c->solicitud_id, 'tipo' => $c->documento_tipo, 'disco' => 'local', 'subido_por' => $c->usuario_id,
                    'estatus' => 'verificado', 'verificado_at' => now(), 'revisado_por' => $admin->id, 'revisado_at' => now(),
                ]);
            }
            $c->update(['estatus' => $aprobar ? 'aprobado' : 'rechazado', 'motivo_rechazo' => $aprobar ? null : $motivo, 'revisado_por' => $admin->id, 'revisado_at' => now()]);

            return $c;
        });

        if ($archivoViejo) {
            Storage::disk('local')->delete($archivoViejo);
        }
        if (! $aprobar && $c->tipo === 'documento') {
            Storage::disk('local')->delete($c->datos['ruta']);
        }
        $this->auditoria->registrar('AUDITORIA_SOLICITUD', $aprobar ? 'Cambio de expediente aprobado' : 'Cambio de expediente rechazado', ['cambio_id' => $c->id, 'solicitud_id' => $c->solicitud_id], 'INFO', $admin, 'solicitud', $c->solicitud_id);
        $c->usuario?->notify(new CambioExpedienteResueltoNotification($c->solicitud_id, $aprobar, (string) $motivo));

        return $c;
    }

    private function sinPendiente(SolicitudOrganizador $s, string $tipo, ?string $documento): void
    {
        if (CambioExpediente::where('solicitud_id', $s->id)->where('tipo', $tipo)->where('documento_tipo', $documento)->where('estatus', 'en_revision')->exists()) {
            throw new SolicitudOrganizadorException('Ya hay un cambio igual en revisión.', 409);
        }
    }

    /** @param  array<string,mixed>  $datos */
    private function registrar(User $u, SolicitudOrganizador $s, string $tipo, ?string $documento, array $datos): CambioExpediente
    {
        $c = CambioExpediente::create(['solicitud_id' => $s->id, 'usuario_id' => $u->id, 'tipo' => $tipo, 'documento_tipo' => $documento, 'datos' => $datos, 'estatus' => 'en_revision']);
        $this->auditoria->registrar('AUDITORIA_SOLICITUD', 'Cambio de expediente enviado a revisión', ['cambio_id' => $c->id, 'solicitud_id' => $s->id, 'tipo' => $tipo, 'documento' => $documento], 'INFO', $u, 'solicitud', $s->id);
        Notification::send(User::where('rol', 'admin')->get(), new CambioExpedienteNotification($s->id, (string) $u->nombre));

        return $c;
    }
}
