<?php

namespace App\Services;

use App\Exceptions\PagoNoConfiguradoException;
use App\Models\Venta;
use App\Support\FrontendUrl;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use MercadoPago\Client\Common\RequestOptions;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Client\Payment\PaymentRefundClient;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Net\MPSearchRequest;
use MercadoPago\Resources\Payment;
use MercadoPago\Resources\Payment\PaymentSearchResult;

/**
 * Encapsula toda la integración con el SDK oficial de Mercado Pago (mercadopago/dx-php ^3.13).
 * No contiene lógica de negocio de KikiiTick (eso vive en CompraService) — solo traduce
 * entre nuestros modelos y las llamadas a la API de Mercado Pago.
 */
class MercadoPagoService
{
    /** Margen por diferencia de reloj entre este servidor y Mercado Pago. */
    private const TOLERANCIA_RELOJ_SEG = 120;

    private const DIAS_SIN_REPETIR_AVISO = 30;

    /** ISO 8601 con milisegundos y desfase, como lo pide Mercado Pago. */
    private const FORMATO_FECHA = 'Y-m-d\TH:i:s.vP';

    public function __construct()
    {
        // Con la variable vacía NO se entrega un token '' al SDK (Mercado Pago respondería 401 y el usuario reintentaría en vano).
        if ($this->estaConfigurado()) {
            MercadoPagoConfig::setAccessToken((string) config('services.mercadopago.access_token'));
        }
    }

    /** ¿Hay credenciales para hablar con Mercado Pago? (RF-22) */
    public function estaConfigurado(): bool
    {
        return trim((string) config('services.mercadopago.access_token')) !== '';
    }

    /**
     * Crea una preferencia de pago para una Venta ya existente (debe estar en estado
     * 'pendiente'; RN-11). El `external_reference` es el id de la Venta con el prefijo del entorno (ver referencia()) para poder
     * correlacionar la notificación del webhook de vuelta a nuestro registro.
     *
     * @param  array<int, array{titulo: string, cantidad: int, precio_unitario: float}>  $boletos
     * @return array{id: string, init_point: string}
     *
     * @throws MPApiException
     * @throws PagoNoConfiguradoException si no hay credenciales
     */
    public function crearPreferencia(Venta $venta, array $boletos): array
    {
        if (! $this->estaConfigurado()) {
            throw new PagoNoConfiguradoException;
        }

        $items = array_map(fn (array $boleto) => [
            'title' => $boleto['titulo'],
            'quantity' => (int) $boleto['cantidad'],
            'unit_price' => (float) $boleto['precio_unitario'],
            'currency_id' => 'MXN',
        ], $boletos);

        // Cargo por servicio como línea de item aparte, para que el desglose en el
        // checkout de Mercado Pago coincida con el que ve el usuario en KikiiTick.
        if ((float) $venta->total_comisiones > 0) {
            $items[] = [
                'title' => 'Cargo por servicio KikiiTick',
                'quantity' => 1,
                'unit_price' => (float) $venta->total_comisiones,
                'currency_id' => 'MXN',
            ];
        }

        // 🐛 Encontrado junto con el mismo bug en ConfirmacionCompraMail::urlConfirmacion():
        // FRONTEND_URL en .env vivía sin esquema ("dominio.com" en vez de
        // "https://dominio.com"). Sin esta guarda, back_urls.success/pending/failure
        // se enviaban a Mercado Pago SIN esquema — su API las trata como URL inválida
        // (o, en el mejor caso, ambiguo), rompiendo el redirect real de pago, no solo
        // el enlace del correo. El valor real de .env ya se corrigió, esta
        // normalización queda como defensa ante una futura mala configuración.
        $frontendUrl = FrontendUrl::base();

        // 🛡️ Las 3 back_urls apuntan a la misma ConfirmacionCompra.vue: el estado real
        // del pago (pendiente/pagado/fallido) se re-consulta ahí contra NUESTRO backend
        // (GET /api/ventas/{id}), nunca se confía en a qué back_url redirigió Mercado
        // Pago como fuente de verdad del resultado del pago.
        $urlConfirmacion = "{$frontendUrl}/confirmacion/{$venta->id}";

        $request = [
            'items' => $items,
            'external_reference' => $this->referencia($venta),
            'back_urls' => [
                'success' => $urlConfirmacion,
                'pending' => $urlConfirmacion,
                'failure' => $urlConfirmacion,
            ],
        ];

        // 🛡️ auto_return solo es válido cuando back_urls.success es una URL pública
        // alcanzable por Mercado Pago — con un FRONTEND_URL de localhost (cualquier
        // entorno de desarrollo), la API rechaza la preferencia COMPLETA con 400
        // "auto_return invalid. back_url.success must be defined" incluso teniendo
        // success correctamente definido. Verificado de forma aislada: la misma
        // petición funciona sin auto_return, y funciona con auto_return si success es
        // una URL https pública — el problema es exclusivamente la combinación
        // auto_return + localhost. Sin auto_return, el usuario simplemente no es
        // redirigido solo automáticamente al pagar (debe hacer clic para volver); no
        // afecta la confirmación real del pago, que siempre se verifica vía webhook +
        // GET /api/ventas/{id}, nunca por a qué back_url redirigió Mercado Pago.
        // También se rechaza con una IP literal o http:// (p. ej. EC2 sin dominio): solo https + dominio real.
        if (FrontendUrl::esPublicaHttps($frontendUrl)) {
            $request['auto_return'] = 'approved';
        }

        // 🛡️ Mismo problema que auto_return, pero con notification_url: Mercado Pago
        // rechaza la preferencia COMPLETA con 400 "notificaction_url attribute must be
        // a valid url" cuando esa URL no es públicamente alcanzable (localhost/127.0.0.1
        // en cualquier entorno de desarrollo sin túnel). Verificado en logs (venta_id 15
        // y 16). En local simplemente omitimos notification_url — el pago sigue
        // procesable manualmente vía GET /api/ventas/{id} contra la API de Mercado Pago;
        // en producción, con una APP_URL pública, sí se envía y el webhook confirma el
        // pago automáticamente (RN-11).
        $backendUrl = url('/api/pagos/webhook');
        if (FrontendUrl::esPublicaHttps($backendUrl)) {
            $request['notification_url'] = $backendUrl;
        }

        // 🛡️ El comprador ya eligió "efectivo" en EventoCheckout.vue (Venta::metodo_pago
        // fijado en CompraService::procesarCompra() antes de llegar aquí) — sin esto,
        // Checkout Pro muestra tarjeta primero por defecto y el usuario tendría que
        // buscar OXXO manualmente entre las demás opciones. default_payment_method_id
        // preselecciona OXXO, y excluded_payment_types oculta tarjeta de crédito/débito
        // para no confundir con un método que el usuario ya descartó explícitamente.
        if (in_array($venta->metodo_pago, ['oxxo', 'efectivo'], true)) {
            $request['payment_methods'] = [
                'default_payment_method_id' => 'oxxo',
                'excluded_payment_types' => [
                    ['id' => 'credit_card'],
                    ['id' => 'debit_card'],
                ],
            ];
        }

        if ($request['payment_methods'] ?? null) {
            $efectivo = true;
        } else {
            // Con tarjeta no se ofrecen medios en efectivo: permitirían saltarse las reglas y plazos del efectivo.
            $efectivo = false;
            $request['payment_methods'] = ['excluded_payment_types' => [['id' => 'ticket'], ['id' => 'atm'], ['id' => 'bank_transfer']]];
        }

        // La preferencia caduca cuando vence el apartado de las butacas: después ya no se debe poder pagar.
        if ($vence = $venta->pagoExpiraAt()) {
            $request['expires'] = true;
            $request['expiration_date_from'] = now()->format(self::FORMATO_FECHA);
            $request['expiration_date_to'] = $vence->format(self::FORMATO_FECHA);
            if ($efectivo) {
                $request['date_of_expiration'] = $vence->format(self::FORMATO_FECHA);
            }
        }

        $preference = $this->enviarPreferencia($request);

        return [
            'id' => (string) $preference->id,
            'init_point' => (string) $preference->init_point,
        ];
    }

    /** Llamada a la API aislada para poder sustituirla en las pruebas. */
    protected function enviarPreferencia(array $peticion): object
    {
        return (new PreferenceClient)->create($peticion);
    }

    /** `external_reference` de una orden en ESTE entorno: prefijo + id (p. ej. «prod-125»). */
    public function referencia(Venta $venta): string
    {
        return $this->prefijoReferencia().$venta->id;
    }

    /**
     * Prefijo configurado (solo letras, números, «-» y «_», hasta 20) terminado en separador; si no hay, se deriva de
     * APP_ENV («prod-» en producción). Cambiarlo deja sin correspondencia a las órdenes que ya estén pendientes.
     */
    public function prefijoReferencia(): string
    {
        $prefijo = substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) config('services.mercadopago.reference_prefix')), 0, 20);
        if ($prefijo === '') {
            $prefijo = app()->environment('production') ? 'prod' : (string) app()->environment();
        }

        return str_ends_with($prefijo, '-') || str_ends_with($prefijo, '_') ? $prefijo : $prefijo.'-';
    }

    /** Orden de ESTE entorno a la que apunta una referencia; null si es de otro entorno o no se reconoce. */
    public function ventaDeReferencia(string $referencia): ?Venta
    {
        $prefijo = $this->prefijoReferencia();
        $id = str_starts_with($referencia, $prefijo) ? substr($referencia, strlen($prefijo)) : $referencia;
        $venta = ctype_digit($id) ? Venta::find((int) $id) : null;

        return $venta && $this->esReferenciaDe($referencia, $venta) ? $venta : null;
    }

    public function esReferenciaDe(string $referencia, Venta $venta): bool
    {
        return in_array($referencia, $this->referenciasDe($venta), true);
    }

    /** @return list<string> la referencia con prefijo y, solo en órdenes anteriores al corte, también la numérica */
    private function referenciasDe(Venta $venta): array
    {
        $referencias = [$this->referencia($venta)];
        $corte = $this->fecha((string) config('services.mercadopago.reference_legacy_until'));
        $creada = $venta->created_at ?? $venta->fecha_venta;

        if ($corte && $creada && Carbon::parse($creada)->lt($corte)) {
            $referencias[] = (string) $venta->id;
        }

        return $referencias;
    }

    /**
     * ¿El pago pertenece a ESTA orden? La referencia debe ser la de este entorno y, como una base recreada repite ids,
     * el pago debe haberse creado (y aprobado) después que la orden, porque no puede existir un pago anterior a su
     * preferencia. Sin fecha legible se considera ajeno.
     */
    public function esPagoDeLaOrden(object $pago, Venta $venta): bool
    {
        if (! $this->esReferenciaDe((string) ($pago->external_reference ?? ''), $venta)) {
            return false;
        }

        $ordenCreada = $venta->created_at ?? $venta->fecha_venta;
        if (! $ordenCreada) {
            return false;
        }
        $desde = Carbon::parse($ordenCreada)->subSeconds(self::TOLERANCIA_RELOJ_SEG);

        $creado = $this->fecha($pago->date_created ?? null);
        if (! $creado || $creado->lt($desde)) {
            return false;
        }

        $aprobado = $this->fecha($pago->date_approved ?? null);

        return ! $aprobado || $aprobado->gte($desde);
    }

    /**
     * Defensa financiera (OWASP A04): un pago «approved» solo confirma la orden si es de esta orden (referencia y fechas)
     * y el monto cobrado es exactamente su total en MXN. Si el monto viene vacío se considera que no coincide.
     * El aviso de monto distinto se registra UNA vez por orden y pago, no en cada ciclo de las tareas programadas.
     */
    public function coincideConVenta(object $pago, Venta $venta): bool
    {
        if (! $this->esPagoDeLaOrden($pago, $venta)) {
            return false;
        }

        $moneda = strtoupper((string) ($pago->currency_id ?? 'MXN'));
        $coincide = $this->montoCoincide($pago, $venta);

        if (! $coincide && Cache::add('mp-monto-no-coincide:'.$venta->id.':'.($pago->id ?? 'sin-id'), true, now()->addDays(self::DIAS_SIN_REPETIR_AVISO))) {
            $monto = $pago->transaction_amount ?? null;
            app(AuditoriaService::class)->registrar('AUDITORIA_PAGO_MONTO_NO_COINCIDE', 'Pago aprobado cuyo monto no coincide con la orden: no se confirma', [
                'venta_id' => $venta->id, 'monto_orden' => (float) $venta->monto_total, 'monto_pagado' => is_numeric($monto) ? (float) $monto : null, 'moneda' => $moneda,
                'payment_id' => $pago->id ?? null, 'accion' => 'Revisión manual: la orden sigue pendiente.',
            ], 'WARN');
        }

        return $coincide;
    }

    /** Igualdad al centavo (se compara en enteros) y en pesos mexicanos. */
    public function montoCoincide(object $pago, Venta $venta): bool
    {
        $monto = $pago->transaction_amount ?? null;

        return is_numeric($monto)
            && (int) round((float) $monto * 100) === (int) round((float) $venta->monto_total * 100)
            && strtoupper((string) ($pago->currency_id ?? 'MXN')) === 'MXN';
    }

    private function fecha(?string $valor): ?Carbon
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }

        try {
            return Carbon::parse($valor);
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * Consulta el estado actual y autoritativo de un pago directamente en la API de
     * Mercado Pago. Nunca se debe confiar en el campo "status" de una notificación de
     * webhook sin esta verificación server-to-server (las notificaciones son solo un
     * aviso ligero de que algo cambió, no la fuente de verdad del estado del pago).
     *
     * @throws MPApiException
     */
    public function obtenerPago(int $paymentId): Payment
    {
        return (new PaymentClient)->get($paymentId);
    }

    /**
     * Devuelve completo un pago (`POST /v1/payments/{id}/refunds`). La clave de idempotencia evita devolver dos veces
     * si se reintenta tras una respuesta perdida.
     *
     * @throws MPApiException
     */
    public function reembolsar(string $pagoId, string $clave): object
    {
        return (new PaymentRefundClient)->refundTotal((int) $pagoId, new RequestOptions(custom_headers: ['X-Idempotency-Key: '.$clave]));
    }

    /**
     * Todos los pagos de ESTA orden, en cualquier estado.
     *
     * @return list<object>
     *
     * @throws MPApiException
     */
    public function buscarPagos(Venta $venta): array
    {
        $pagos = [];
        foreach ($this->referenciasDe($venta) as $referencia) {
            foreach ($this->consultarPagos($referencia)->results ?? [] as $pago) {
                if ($this->esPagoDeLaOrden($pago, $venta)) {
                    $pagos[] = $pago;
                }
            }
        }

        return $pagos;
    }

    /**
     * Busca en la API de Mercado Pago si existe un pago aprobado para esta Venta,
     * sin depender de un payment_id conocido de antemano (a diferencia de
     * obtenerPago()). Usado por el comando de reconciliación programada
     * (kikiitick:reconciliar-pagos-pendientes) como red de seguridad cuando ni el
     * webhook ni el retorno del usuario a ConfirmacionCompra.vue llegaron a
     * confirmar el pago.
     *
     * @throws MPApiException
     */
    public function buscarPagoAprobado(Venta $venta): Payment|PaymentSearchResult|null
    {
        $resultados = [];
        foreach ($this->referenciasDe($venta) as $referencia) {
            foreach ($this->consultarPagos($referencia)->results ?? [] as $pago) {
                $resultados[] = $pago;
            }
        }

        return $this->primerPagoAprobado((object) ['results' => $resultados], $venta);
    }

    /** Llamada a la API aislada para poder sustituirla en las pruebas. */
    protected function consultarPagos(string $referencia): object
    {
        return (new PaymentClient)->search(new MPSearchRequest(30, 0, [
            'external_reference' => $referencia,
            'sort' => 'date_created',
            'criteria' => 'desc',
        ]));
    }

    /**
     * PaymentClient::search() devuelve un PaymentSearch cuyo ->results es una lista de PaymentSearchResult (no Payment).
     * Solo considera pagos aprobados DE ESTA orden (ver esPagoDeLaOrden) y prefiere el del monto exacto. Si únicamente hay
     * uno propio por otro monto lo devuelve para que NO se cancele la orden (hubo cobro: revisión manual); null si no hay.
     */
    public function primerPagoAprobado(object $resultado, Venta $venta): Payment|PaymentSearchResult|null
    {
        $lista = $resultado->results ?? null;
        if (! is_iterable($lista)) {
            return null;
        }

        $otroMonto = null;
        foreach ($lista as $pago) {
            // 🛡️ El filtro de búsqueda ya restringe por external_reference, pero se re-verifica aquí junto con las fechas.
            if (($pago->status ?? null) !== 'approved' || ! $this->esPagoDeLaOrden($pago, $venta)) {
                continue;
            }
            if ($this->montoCoincide($pago, $venta)) {
                return $pago;
            }
            $otroMonto ??= $pago;
        }

        return $otroMonto;
    }
}
