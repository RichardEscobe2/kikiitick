<?php

namespace App\Services;

use App\Enums\EstatusSolicitud;
use App\Enums\TipoDocumento;
use App\Exceptions\LayoutInvalidoException;
use App\Exceptions\SolicitudOrganizadorException;
use App\Mail\OrganizadorAprobadoMail;
use App\Models\SolicitudOrganizador;
use App\Models\SolicitudRecinto;
use App\Models\Teatro;
use App\Models\User;
use App\Notifications\CotizacionAceptadaNotification;
use App\Notifications\CotizacionListaNotification;
use App\Notifications\SolicitudRechazadaNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Contratación SaaS (renta anual por recinto): del alta de la solicitud a la materialización de los recintos.
 *
 *   pendiente_cotizacion ──cotizar──▶ cotizada ──aceptar──▶ en_espera_pago ──aprobar──▶ aprobada
 *            └───────────────┴──────────────┴──rechazar / declinar──▶ rechazada
 *
 * Un cliente envía un `alta_organizador`; un organizador ya aprobado envía `ampliacion_recintos`. Los recintos
 * viven en `solicitud_recintos` (con su plano); solo al aprobar, el admin decide cuáles se materializan en
 * `teatros` + `layouts_recinto` + `asientos`. Ningún organizador crea recintos por su cuenta.
 */
class SolicitudOrganizadorService
{
    private const CAMPOS_FISCALES = [
        'razon_social', 'rfc', 'regimen_fiscal', 'domicilio_fiscal', 'codigo_postal_fiscal',
        'representante_legal', 'telefono_contacto', 'correo_facturacion',
    ];

    public function __construct(
        private readonly LayoutRecintoService $layouts,
        private readonly LayoutGeneratorService $generador,
        private readonly SuscripcionService $suscripciones,
        private readonly AuditoriaService $auditoria,
        private readonly SolicitudDocumentoService $documentos,
    ) {}

    // ── Alta de la solicitud ─────────────────────────────────────────────────────

    /** @throws SolicitudOrganizadorException 409 con el id de la solicitud abierta, para que el cliente pueda llevar al usuario a ella. */
    private function exigirSinSolicitudAbierta(User $usuario): void
    {
        $abierta = SolicitudOrganizador::where('usuario_id', $usuario->id)->abiertas()->orderByDesc('id')->first();
        if ($abierta) {
            throw new SolicitudOrganizadorException(
                'Ya tienes una solicitud en proceso. Espera su resolución antes de enviar otra.',
                409,
                [],
                ['solicitud_id' => $abierta->id, 'estatus' => $abierta->estatus],
            );
        }
    }

    /**
     * @param  array<string,mixed>  $data  datos validados por SolicitudOrganizadorRequest
     * @param  array<string,UploadedFile>  $archivos  constancia_fiscal / identificacion_oficial
     *
     * @throws SolicitudOrganizadorException
     */
    public function crear(User $usuario, array $data, array $archivos = []): SolicitudOrganizador
    {
        $tipo = match (true) {
            $usuario->rol === 'cliente' => SolicitudOrganizador::TIPO_ALTA,
            $usuario->rol === 'organizador' && $usuario->estatus_organizador === 'aprobado' => SolicitudOrganizador::TIPO_AMPLIACION,
            default => throw new SolicitudOrganizadorException('Solo un cliente o un organizador aprobado puede enviar una solicitud.', 403),
        };

        // Pre-chequeo barato (falla rápido antes de armar los planos). La comprobación AUTORITATIVA se repite dentro de la
        // transacción con el usuario bloqueado: así dos envíos simultáneos del mismo usuario se serializan (RN-25).
        $this->exigirSinSolicitudAbierta($usuario);

        // La ampliación reutiliza los datos fiscales ya aprobados si no se vuelven a enviar.
        if ($tipo === SolicitudOrganizador::TIPO_AMPLIACION) {
            $previa = SolicitudOrganizador::where('usuario_id', $usuario->id)->where('estatus', SolicitudOrganizador::APROBADA)->orderByDesc('id')->first();
            foreach (self::CAMPOS_FISCALES as $campo) {
                if (empty($data[$campo]) && $previa) {
                    $data[$campo] = $previa->{$campo};
                }
            }
            if (empty($data['rfc']) || empty($data['razon_social'])) {
                throw new SolicitudOrganizadorException('Faltan los datos fiscales de la solicitud.', 422, ['razon_social' => ['Los datos fiscales son obligatorios.']]);
            }
        }

        $recintos = [];
        foreach (array_values($data['recintos']) as $i => $recinto) {
            $recintos[] = $this->prepararRecinto($recinto, $i);
        }

        $solicitud = DB::transaction(function () use ($usuario, $tipo, $data, $archivos, $recintos) {
            User::whereKey($usuario->id)->lockForUpdate()->first();
            $this->exigirSinSolicitudAbierta($usuario);

            $solicitud = SolicitudOrganizador::create(array_merge(
                ['usuario_id' => $usuario->id, 'tipo_solicitud' => $tipo, 'estatus' => SolicitudOrganizador::PENDIENTE_COTIZACION],
                array_intersect_key($data, array_flip(array_merge(self::CAMPOS_FISCALES, ['descripcion']))),
            ));

            foreach ($archivos as $campo => $archivo) {
                if ($archivo instanceof UploadedFile && in_array($campo, ['constancia_fiscal', 'identificacion_oficial'], true)) {
                    $solicitud->documentos()->create([
                        'tipo' => $campo === 'constancia_fiscal' ? TipoDocumento::ConstanciaFiscal->value : TipoDocumento::IdentificacionOficial->value,
                        'ruta' => $archivo->store("solicitudes/{$solicitud->id}"),
                        'nombre_original' => $archivo->getClientOriginalName(),
                        'mime' => $archivo->getClientMimeType(),
                        'tamano_bytes' => $archivo->getSize(),
                        'subido_por' => $usuario->id,
                    ]);
                }
            }

            foreach ($recintos as $recinto) {
                $solicitud->recintos()->create($recinto);
            }

            if ($tipo === SolicitudOrganizador::TIPO_ALTA) {
                $usuario->update(['estatus_organizador' => 'pendiente']);
            }

            return $solicitud->load('recintos');
        }, attempts: 3);

        $this->auditar('Solicitud enviada', $solicitud, ['tipo' => $tipo, 'recintos' => $solicitud->recintos->count()], $usuario);

        return $solicitud;
    }

    /**
     * Normaliza un recinto pedido: si el solicitante dibujó el plano se valida; si solo dio filas × asientos por
     * fila, se genera con LayoutGeneratorService (y queda guardado el plano exacto que revisará el admin).
     *
     * @return array<string,mixed>
     */
    private function prepararRecinto(array $r, int $indice): array
    {
        $tipo = $r['tipo_escenario'];
        $capacidad = (int) $r['capacidad_declarada'];

        if (! empty($r['layout_json'])) {
            $celdas = array_map(fn ($c) => ['fila' => (int) $c['fila'], 'columna' => (int) $c['columna'], 'tipo' => $c['tipo']], $r['layout_json']);
            $filas = (int) $r['filas'];
            $columnas = (int) $r['columnas'];
        } else {
            try {
                $g = $this->generador->generar($tipo, (int) $r['filas'], (int) $r['columnas']);
            } catch (InvalidArgumentException $e) {
                throw new SolicitudOrganizadorException($e->getMessage(), 422, ["recintos.{$indice}.filas" => [$e->getMessage()]]);
            }
            [$celdas, $filas, $columnas] = [$g['celdas'], $g['filas'], $g['columnas']];
        }

        $errores = $this->layouts->validar(new Teatro(['capacidad_total' => $capacidad]), $filas, $columnas, $tipo, $celdas);
        if ($errores) {
            throw new SolicitudOrganizadorException($errores[0], 422, ["recintos.{$indice}.layout_json" => $errores]);
        }

        return [
            'nombre' => trim($r['nombre']),
            'ubicacion' => trim($r['ubicacion']),
            'ciudad' => filled($r['ciudad'] ?? null) ? trim($r['ciudad']) : null,
            'capacidad_declarada' => $capacidad,
            'filas' => $filas,
            'columnas' => $columnas,
            'tipo_escenario' => $tipo,
            'layout_json' => $celdas,
            'estatus_revision' => 'pendiente',
        ];
    }

    // ── Cotización y contratación ────────────────────────────────────────────────

    /**
     * Cotiza la solicitud: renta anual por recinto (el total se deriva), comisión en PORCENTAJE (RN-21), duración del
     * contrato en MESES (RN-22), cuenta para el pago y vigencia de la propuesta. Exige los documentos requeridos ya
     * VERIFICADOS (RN-27) y avisa al solicitante cuando la cotización queda lista.
     *
     * @param  array{rentas_por_recinto:array<int|string,numeric>, comision_porcentaje:numeric, meses_contrato:int, datos_bancarios:array{banco:string,beneficiario:string,clabe:string}, vigencia_dias?:?int, notas_cotizacion?:?string}  $d
     */
    public function cotizar(SolicitudOrganizador $solicitud, array $d): SolicitudOrganizador
    {
        $this->exigirReglasComerciales((float) $d['comision_porcentaje'], (int) $d['meses_contrato']);

        $s = DB::transaction(function () use ($solicitud, $d) {
            $s = $this->bloquear($solicitud);
            $this->exigirTransicion($s, EstatusSolicitud::Cotizada, 'cotizar');
            $this->exigirDocumentosVerificados($s);

            $recintos = $s->recintos()->get();
            $rentas = collect($d['rentas_por_recinto'])->mapWithKeys(fn ($monto, $id) => [(int) $id => round((float) $monto, 2)]);
            if ($rentas->keys()->sort()->values()->all() !== $recintos->pluck('id')->sort()->values()->all()) {
                throw new SolicitudOrganizadorException('Indica la renta anual de cada recinto de la solicitud, ni más ni menos.', 422, [
                    'rentas_por_recinto' => ['Debe cotizarse exactamente cada recinto de la solicitud.'],
                ]);
            }

            foreach ($recintos as $recinto) {
                $recinto->update(['renta_anual_cotizada' => $rentas[$recinto->id]]);
            }

            $banco = $d['datos_bancarios'];
            $s->update([
                'estatus' => SolicitudOrganizador::COTIZADA,
                'monto_anual_cotizado' => $rentas->sum(),
                'comision_porcentaje' => round((float) $d['comision_porcentaje'], 2),
                'meses_contrato' => (int) $d['meses_contrato'],
                'notas_cotizacion' => $d['notas_cotizacion'] ?? null,
                'datos_bancarios' => ['banco' => $banco['banco'], 'beneficiario' => $banco['beneficiario'], 'clabe' => preg_replace('/\s+/', '', $banco['clabe'])],
                // Texto plano para lectores antiguos de la columna heredada.
                'datos_bancarios_pago' => "Banco: {$banco['banco']}\nBeneficiario: {$banco['beneficiario']}\nCLABE: ".preg_replace('/\s+/', '', $banco['clabe'])."\nReferencia: {$s->referenciaPago()}",
                'cotizada_at' => now(),
                'cotizacion_vigente_hasta' => now()->addDays($d['vigencia_dias'] ?? config('kikitick.vigencia_cotizacion_dias')),
                // Volver a cotizar anula cualquier aceptación anterior (y su evidencia).
                'aceptada_cliente_at' => null, 'terminos_version' => null, 'terminos_aceptados_at' => null, 'aceptacion_ip' => null, 'aceptacion_huella' => null,
            ]);

            return $s->fresh('recintos');
        }, attempts: 3);

        $this->auditar('Solicitud cotizada', $s, ['monto_anual' => (float) $s->monto_anual_cotizado, 'recintos' => $s->recintos->count(), 'comision_porcentaje' => (float) $s->comision_porcentaje, 'meses' => (int) $s->meses_contrato]);

        $total = round((float) $s->monto_anual_cotizado * (1 + (float) config('kikitick.iva')), 2);
        $s->usuario?->notify(new CotizacionListaNotification($s->id, '$'.number_format($total, 2), $s->cotizacion_vigente_hasta->translatedFormat('d \\d\\e F \\d\\e Y')));

        return $s;
    }

    /** RN-21 y RN-22: la misma regla que el FormRequest, por si otra ruta llama a `cotizar()`. */
    private function exigirReglasComerciales(float $comision, int $meses): void
    {
        $maxComision = (float) config('kikitick.comision_maxima');
        if ($comision < 0 || $comision > $maxComision) {
            throw new SolicitudOrganizadorException("La comisión no puede ser mayor a {$maxComision} %.", 422, ['comision_porcentaje' => ["La comisión debe estar entre 0 y {$maxComision} %."]]);
        }
        $maxMeses = (int) config('kikitick.contrato_meses_maximo');
        if ($meses < 1 || $meses > $maxMeses) {
            throw new SolicitudOrganizadorException("La vigencia máxima del contrato es de {$maxMeses} meses.", 422, ['meses_contrato' => ["La vigencia máxima del contrato es de {$maxMeses} meses."]]);
        }
    }

    /** RN-27: no se cotiza mientras falte un documento requerido o no esté verificado. */
    private function exigirDocumentosVerificados(SolicitudOrganizador $s): void
    {
        $s->load('documentos');
        $pendientes = $s->documentosPendientes();
        if ($pendientes !== []) {
            throw new SolicitudOrganizadorException('Verifica los documentos requeridos antes de cotizar.', 422, ['documentos' => $pendientes]);
        }
    }

    /** El admin registra (o corrige) los datos de pago mientras se firma el contrato (PDF del expediente) y se valida el pago. */
    public function registrarContrato(SolicitudOrganizador $solicitud, ?string $datosBancarios): SolicitudOrganizador
    {
        return DB::transaction(function () use ($solicitud, $datosBancarios) {
            $s = $this->bloquear($solicitud);
            $this->exigirEstado($s, [SolicitudOrganizador::COTIZADA, SolicitudOrganizador::EN_ESPERA_PAGO], 'registrar datos de pago en');
            $s->update(['datos_bancarios_pago' => $datosBancarios ?? $s->datos_bancarios_pago]);

            return $s->fresh('recintos');
        }, attempts: 3);
    }

    /**
     * RN-28 · El solicitante acepta la cotización de forma vinculante: términos aceptados + firma digital (PNG) +
     * identificación oficial (si no tiene una ya verificada), todo en UNA transacción. Deja evidencia: versión de
     * términos, fecha, IP y una huella SHA-256 del contenido aceptado. Firma electrónica simple: el sistema guarda la
     * evidencia, no dictamina su suficiencia jurídica.
     */
    public function aceptarCotizacion(SolicitudOrganizador $solicitud, User $usuario, UploadedFile $firma, ?UploadedFile $identificacion, string $ip): SolicitudOrganizador
    {
        $s = DB::transaction(function () use ($solicitud, $usuario, $firma, $identificacion, $ip) {
            $s = $this->bloquear($solicitud);
            $this->exigirTransicion($s, EstatusSolicitud::EnEsperaPago, 'aceptar');
            if ($s->cotizacion_vigente_hasta && $s->cotizacion_vigente_hasta->isPast()) {
                throw new SolicitudOrganizadorException('La cotización venció. Solicita una nueva cotización para continuar.', 409);
            }

            $s->load('documentos', 'recintos');
            $ineVerificada = $s->documentos->contains(fn ($d) => $d->tipo === TipoDocumento::IdentificacionOficial->value && $d->estaVerificado());
            if (! $ineVerificada && ! $identificacion) {
                throw new SolicitudOrganizadorException('Adjunta tu identificación oficial vigente.', 422, ['identificacion' => ['Adjunta tu identificación oficial vigente.']]);
            }

            $docFirma = $this->documentos->guardar($s, TipoDocumento::FirmaDigital, $firma, $usuario);
            if (! $ineVerificada && $identificacion) {
                $this->documentos->guardar($s, TipoDocumento::IdentificacionOficial, $identificacion, $usuario);
            }

            $version = (string) config('kikitick.terminos_version');
            $huella = hash('sha256', json_encode([
                'solicitud' => $s->id,
                'rentas' => $s->recintos->sortBy('id')->mapWithKeys(fn ($r) => [$r->id => (float) $r->renta_anual_cotizada])->all(),
                'comision_porcentaje' => (float) $s->comision_porcentaje,
                'meses_contrato' => (int) $s->meses_contrato,
                'monto' => (float) $s->monto_anual_cotizado,
                'terminos' => $version,
                'firma_sha256' => hash_file('sha256', Storage::disk($docFirma->disco)->path($docFirma->ruta)),
            ], JSON_UNESCAPED_UNICODE));

            $s->update([
                'estatus' => SolicitudOrganizador::EN_ESPERA_PAGO, 'aceptada_cliente_at' => now(),
                'terminos_version' => $version, 'terminos_aceptados_at' => now(), 'aceptacion_ip' => $ip, 'aceptacion_huella' => $huella,
            ]);

            return $s->fresh('recintos');
        }, attempts: 3);

        $this->auditar('Cotización aceptada por el solicitante', $s, ['terminos' => $s->terminos_version], $usuario);

        Notification::send(User::where('rol', 'admin')->get(), new CotizacionAceptadaNotification($s->id, (string) $usuario->nombre));

        return $s;
    }

    /** El solicitante avisa que ya hizo la transferencia (el admin la confirma después). */
    public function reportarPago(SolicitudOrganizador $solicitud, ?string $referencia = null): SolicitudOrganizador
    {
        $s = DB::transaction(function () use ($solicitud) {
            $s = $this->bloquear($solicitud);
            $this->exigirEstado($s, [SolicitudOrganizador::EN_ESPERA_PAGO], 'reportar el pago de');
            $s->update(['pago_reportado_at' => now()]);

            return $s->fresh('recintos');
        }, attempts: 3);

        $this->auditar('Pago reportado por el solicitante', $s, ['referencia' => $referencia]);

        return $s;
    }

    /** El admin confirma que el pago llegó: requisito para aprobar. */
    public function confirmarPago(SolicitudOrganizador $solicitud, User $admin): SolicitudOrganizador
    {
        $s = DB::transaction(function () use ($solicitud, $admin) {
            $s = $this->bloquear($solicitud);
            $this->exigirEstado($s, [SolicitudOrganizador::EN_ESPERA_PAGO], 'confirmar el pago de');
            // RN-28: sin aceptación formal (términos + firma) e identificación verificada no se activa el contrato.
            $s->load('documentos');
            $firma = $s->documentos->contains(fn ($d) => $d->tipo === TipoDocumento::FirmaDigital->value);
            $ine = $s->documentos->contains(fn ($d) => $d->tipo === TipoDocumento::IdentificacionOficial->value && $d->estaVerificado());
            if (! $s->terminos_aceptados_at || ! $firma || ! $ine) {
                throw new SolicitudOrganizadorException('Falta la firma o la identificación verificada del solicitante.', 422, ['aceptacion' => ['Falta la firma o la identificación verificada del solicitante.']]);
            }
            $s->update(['pago_confirmado_at' => now(), 'pago_confirmado_por' => $admin->id]);

            return $s->fresh('recintos');
        }, attempts: 3);

        $this->auditar('Pago confirmado por el administrador', $s, [], $admin);

        return $s;
    }

    /** Rechazo del admin o cotización declinada por el solicitante (mismo estado final). */
    public function rechazar(SolicitudOrganizador $solicitud, ?string $motivo = null, string $cerradaPor = 'admin'): SolicitudOrganizador
    {
        $s = DB::transaction(function () use ($solicitud, $motivo, $cerradaPor) {
            $s = $this->bloquear($solicitud);
            $this->exigirTransicion($s, EstatusSolicitud::Rechazada, 'rechazar');
            $s->update(['estatus' => SolicitudOrganizador::RECHAZADA, 'motivo_rechazo' => $motivo, 'resuelta_at' => now(), 'cerrada_por' => $cerradaPor]);
            $s->recintos()->where('estatus_revision', 'pendiente')->update(['estatus_revision' => 'rechazado', 'motivo_rechazo' => $motivo]);

            // Un cliente conserva su rol y puede volver a solicitar; un organizador activo no se toca.
            if ($s->tipo_solicitud === SolicitudOrganizador::TIPO_ALTA) {
                User::whereKey($s->usuario_id)->where('rol', 'cliente')->update(['estatus_organizador' => 'rechazado']);
            }

            return $s->fresh('recintos');
        }, attempts: 3);

        $this->auditar($cerradaPor === 'solicitante' ? 'Cotización declinada por el solicitante' : 'Solicitud rechazada por el administrador', $s, ['motivo' => $motivo]);

        // A-02: solo cuando cierra el administrador se avisa al solicitante, con el motivo exacto (el propio solicitante ya lo sabe).
        if ($cerradaPor === 'admin') {
            $s->usuario?->notify(new SolicitudRechazadaNotification($s->id, (string) $motivo));
        }

        return $s;
    }

    // ── Aprobación selectiva y materialización ───────────────────────────────────

    /**
     * Confirma contrato y pago, aprueba solo los recintos indicados (el resto queda rechazado) y los
     * materializa. Promueve a `organizador` a un cliente.
     *
     * @param  array<int,int|string>  $recintosAprobados  ids de solicitud_recintos
     * @param  array<int|string,string>  $motivos  motivo de rechazo por id de recinto no aprobado
     */
    public function aprobar(SolicitudOrganizador $solicitud, array $recintosAprobados, array $motivos = []): SolicitudOrganizador
    {
        $aprobados = array_map('intval', $recintosAprobados);

        $resultado = DB::transaction(function () use ($solicitud, $aprobados, $motivos) {
            $s = $this->bloquear($solicitud);
            $this->exigirTransicion($s, EstatusSolicitud::Aprobada, 'aprobar');
            if (! $s->pago_confirmado_at) {
                throw new SolicitudOrganizadorException('Confirma el pago de la suscripción antes de aprobar la solicitud.', 409);
            }

            $recintos = $s->recintos()->get();
            $desconocidos = array_diff($aprobados, $recintos->pluck('id')->all());
            if ($desconocidos) {
                throw new SolicitudOrganizadorException('Hay recintos que no pertenecen a esta solicitud.', 422, ['recintos_aprobados' => ['Recintos inválidos: '.implode(', ', $desconocidos)]]);
            }
            if (! $aprobados) {
                throw new SolicitudOrganizadorException('Aprueba al menos un recinto o rechaza la solicitud.', 422, ['recintos_aprobados' => ['Debes aprobar al menos un recinto.']]);
            }

            $dueno = User::findOrFail($s->usuario_id);
            $teatros = collect();
            foreach ($recintos as $recinto) {
                if (in_array($recinto->id, $aprobados, true)) {
                    $teatros->push($this->materializar($recinto, $dueno));
                } else {
                    $recinto->update(['estatus_revision' => 'rechazado', 'motivo_rechazo' => $motivos[$recinto->id] ?? null]);
                }
            }

            $this->suscripciones->crearDesdeSolicitud($s, $recintos->whereIn('id', $aprobados), $teatros);

            $promovido = $dueno->rol === 'cliente';
            $dueno->update(['rol' => 'organizador', 'estatus_organizador' => 'aprobado']);
            $s->update(['estatus' => SolicitudOrganizador::APROBADA, 'resuelta_at' => now()]);

            return [$s->fresh('recintos'), $dueno->fresh(), $promovido];
        }, attempts: 3);

        [$s, $dueno, $promovido] = $resultado;
        $this->auditar('Solicitud aprobada', $s, ['recintos_aprobados' => $s->recintos->where('estatus_revision', 'aprobado')->count(), 'recintos_rechazados' => $s->recintos->where('estatus_revision', 'rechazado')->count()]);
        if ($promovido) {
            try {
                Mail::to($dueno->correo)->send(new OrganizadorAprobadoMail($dueno));
            } catch (\Throwable $e) {
                Log::error('Error al enviar el correo de aprobación de organizador: '.$e->getMessage(), ['usuario_id' => $dueno->id]);
            }
        }

        return $s;
    }

    /** Crea el `Teatro` del solicitante con su layout inicial publicado y sus `asientos` reales. */
    private function materializar(SolicitudRecinto $recinto, User $dueno): Teatro
    {
        if ($recinto->teatro_generado_id && ($existente = Teatro::find($recinto->teatro_generado_id))) {
            return $existente; // idempotente: ya se había materializado
        }

        $teatro = Teatro::create([
            'usuario_id' => $dueno->id,
            'nombre' => $recinto->nombre,
            'ubicacion' => $recinto->ubicacion,
            'ciudad' => $recinto->ciudad,
            'capacidad_total' => $recinto->capacidad_declarada,
        ]);

        try {
            if ($recinto->layout_json) {
                $this->layouts->crearInicialDesdeCeldas($teatro, $recinto->filas, $recinto->columnas, $recinto->tipo_escenario, $recinto->layout_json);
            } else {
                $this->layouts->crearInicial($teatro, ['tipo' => $recinto->tipo_escenario, 'filas' => $recinto->filas, 'asientos_por_fila' => $recinto->columnas], true);
            }
        } catch (LayoutInvalidoException|InvalidArgumentException $e) {
            throw new SolicitudOrganizadorException("El plano del recinto «{$recinto->nombre}» no es válido: {$e->getMessage()}", 422);
        }

        $recinto->update(['estatus_revision' => 'aprobado', 'motivo_rechazo' => null, 'teatro_generado_id' => $teatro->id]);

        return $teatro;
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    /** Historial de la solicitud: cada transición queda en `auditoria_eventos` ligada a la solicitud. */
    private function auditar(string $descripcion, SolicitudOrganizador $s, array $contexto = [], ?User $actor = null): void
    {
        $this->auditoria->registrar('AUDITORIA_SOLICITUD', $descripcion, ['solicitud_id' => $s->id, 'estatus' => $s->estatus] + $contexto, 'INFO', $actor, 'solicitud', $s->id);
    }

    private function bloquear(SolicitudOrganizador $solicitud): SolicitudOrganizador
    {
        return SolicitudOrganizador::whereKey($solicitud->id)->lockForUpdate()->firstOrFail();
    }

    /** Transiciones del ciclo de vida: una sola tabla (EstatusSolicitud::puedePasarA) en vez de listas repartidas. */
    private function exigirTransicion(SolicitudOrganizador $s, EstatusSolicitud $destino, string $accion): void
    {
        $actual = EstatusSolicitud::tryFrom($s->estatus);
        if (! $actual || ! $actual->puedePasarA($destino)) {
            throw new SolicitudOrganizadorException("No se puede {$accion} una solicitud en estatus «{$s->estatus}».", 409);
        }
    }

    /** @param array<int,string> $permitidos */
    private function exigirEstado(SolicitudOrganizador $s, array $permitidos, string $accion): void
    {
        if (! in_array($s->estatus, $permitidos, true)) {
            throw new SolicitudOrganizadorException("No se puede {$accion} una solicitud en estatus «{$s->estatus}».", 409);
        }
    }
}
