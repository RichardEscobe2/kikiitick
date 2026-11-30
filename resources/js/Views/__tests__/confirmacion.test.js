import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { ordenId: '55' }, query: { payment_id: '123', status: 'approved' } }) }));
vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async (t) => `data:image/png;base64,${t}`) } }));

import QRCode from 'qrcode';
import ConfirmacionCompra from '../ConfirmacionCompra.vue';
import FichaOxxo from '../FichaOxxo.vue';
import { estadoOrden, vencimientoEfectivo } from '../../utils/orden';

const stubs = { RouterLink: { props: ['to'], template: '<a :data-to="JSON.stringify(to)"><slot /></a>' } };
const ORDEN = (extra = {}) => ({
    id: 55, folio: 'KT-000055', estatus_pago: 'pagado', metodo_pago: 'tarjeta', fecha_venta: '2030-12-01T10:00:00Z',
    monto_neto: 600, total_comisiones: 34, monto_total: 634,
    evento: { id: 7, titulo: 'Torneo Estelar', fecha_hora: '2030-12-12T20:00:00', imagen_url: 'x.jpg', teatro: { nombre: 'Arena Neza' } },
    boletos: [
        { numero_control: 'KT-1', token_qr: 'tok-1', seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 1, estatus: 'pendiente' },
        { numero_control: 'KT-2', token_qr: 'tok-2', seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 2, estatus: 'validado' },
    ],
    ...extra,
});
async function montar(componente, orden) {
    api.get.mockResolvedValue(orden);
    const w = mount(componente, { global: { stubs } });
    await flushPromises();

    return w;
}

describe('estadoOrden / vencimientoEfectivo', () => {
    it('mapea estatus_pago + método a los cinco estados reales', () => {
        expect(estadoOrden({ estatus_pago: 'pagado' })).toBe('pagada');
        expect(estadoOrden({ estatus_pago: 'pendiente', metodo_pago: 'tarjeta' })).toBe('pendiente');
        expect(estadoOrden({ estatus_pago: 'pendiente', metodo_pago: 'oxxo' })).toBe('pendiente_oxxo');
        expect(estadoOrden({ estatus_pago: 'fallido' })).toBe('fallida');
        expect(estadoOrden({ estatus_pago: 'cancelado' })).toBe('cancelada');
        expect(estadoOrden({ estatus_pago: 'reembolso_pendiente' })).toBe('reembolso');
        expect(estadoOrden({ estatus_pago: 'reembolsado' })).toBe('reembolsada');
        expect(estadoOrden({ estatus_pago: 'contracargo' })).toBe('contracargo');
    });

    it('el efectivo vence 12 h después de crear la orden', () => {
        expect(vencimientoEfectivo('2030-12-01T10:00:00Z').toISOString()).toBe('2030-12-01T22:00:00.000Z');
        expect(vencimientoEfectivo(null)).toBeNull();
    });
});

describe('ConfirmacionCompra', () => {
    beforeEach(() => { vi.clearAllMocks(); });
    afterEach(() => vi.useRealTimers());

    it('pagada: confirma, dibuja un QR por boleto con su token real y muestra el desglose exacto', async () => {
        const w = await montar(ConfirmacionCompra, ORDEN());
        expect(w.find('[data-testid="estado"]').attributes('data-estado')).toBe('pagada');
        expect(w.text()).toContain('¡Compra confirmada!');
        expect(QRCode.toDataURL).toHaveBeenCalledWith('tok-1', expect.any(Object));
        expect(QRCode.toDataURL).toHaveBeenCalledWith('tok-2', expect.any(Object));
        expect(w.findAll('img[alt^="Código QR"]')).toHaveLength(2);
        expect(w.find('[data-testid="monto-neto"]').text()).toBe('$600.00');
        expect(w.find('[data-testid="comisiones"]').text()).toBe('$34.00');
        expect(w.find('[data-testid="monto-total"]').text()).toBe('$634.00 MXN');
        expect(w.text()).toContain('Validado');
        expect(w.text()).toContain('Vigente');
    });

    it('pagada: desglosa por zona con los valores congelados, ofrece copiar el folio y menciona la factura solicitada', async () => {
        const w = await montar(ConfirmacionCompra, ORDEN({
            lineas: [{ zona_nombre: 'Ring', cantidad: 2, precio_unitario: 300, comision_unitaria: 17 }], requiere_factura: true,
            evento: { id: 7, titulo: 'Torneo Estelar', subtitulo: 'Noche de campeones', fecha_hora: '2030-12-12T20:00:00', apertura_puertas_minutos: 90, teatro: { nombre: 'Arena Neza', ciudad: 'Nezahualcóyotl' } },
        }));
        expect(w.find('[data-testid="linea"]').text()).toContain('2 × Ring');
        expect(w.find('[data-testid="linea"]').text()).toContain('$600.00');
        expect(w.find('[data-testid="evento-resumen"]').text()).toContain('Arena Neza, Nezahualcóyotl');
        expect(w.find('[data-testid="puertas"]').text()).toContain('18:30');
        expect(w.find('[data-testid="factura"]').text()).toContain('Solicitaste factura');
        expect(w.findAll('button[aria-label="Copiar número de control"]')).toHaveLength(2);
    });

    it('sin factura no la menciona y no promete CFDI, wallet ni seguros', async () => {
        const t = (await montar(ConfirmacionCompra, ORDEN({ requiere_factura: false }))).text();
        expect(t).not.toContain('Solicitaste factura');
        expect(t).not.toMatch(/CFDI|wallet|seguro de reembolso|timbrad/i);
    });

    it('pendiente de OXXO: usa el vencimiento que informa el servidor y no muestra QR', async () => {
        const w = await montar(ConfirmacionCompra, ORDEN({ estatus_pago: 'pendiente', metodo_pago: 'oxxo', pago_expira_at: '2030-12-02T15:30:00Z',
            boletos: [{ seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 1 }] }));
        expect(w.find('[data-testid="estado"]').attributes('data-estado')).toBe('pendiente_oxxo');
        expect(w.findAll('img[alt^="Código QR"]')).toHaveLength(0);
        expect(w.text()).toContain('Ring · Fila A · Asiento 1');
        expect(w.text()).toContain('Los códigos QR aparecen aquí cuando se confirme el pago');
    });

    it('reenvía los parámetros de Mercado Pago al backend para que verifique el pago', async () => {
        await montar(ConfirmacionCompra, ORDEN());
        expect(api.get).toHaveBeenCalledWith('/api/ventas/55', { params: { payment_id: '123', status: 'approved' }, silencioso: true });
    });

    it('pendiente (tarjeta): sin QR, se actualiza sola cada 15 s y al confirmarse deja de consultar', async () => {
        vi.useFakeTimers();
        const w = await montar(ConfirmacionCompra, ORDEN({ estatus_pago: 'pendiente' }));
        expect(w.find('[data-testid="estado"]').attributes('data-estado')).toBe('pendiente');
        expect(w.findAll('img[alt^="Código QR"]')).toHaveLength(0);
        expect(QRCode.toDataURL).not.toHaveBeenCalled();

        api.get.mockResolvedValue(ORDEN());
        await vi.advanceTimersByTimeAsync(15000);
        await flushPromises();
        expect(w.find('[data-testid="estado"]').attributes('data-estado')).toBe('pagada');
        const llamadas = api.get.mock.calls.length;
        await vi.advanceTimersByTimeAsync(60000);
        expect(api.get.mock.calls.length).toBe(llamadas);
    });

    it('pendiente OXXO: explica cómo pagar con la ficha de Mercado Pago y NO inventa referencia ni código de barras', async () => {
        const w = await montar(ConfirmacionCompra, ORDEN({ estatus_pago: 'pendiente', metodo_pago: 'oxxo' }));
        expect(w.find('[data-testid="estado"]').attributes('data-estado')).toBe('pendiente_oxxo');
        expect(w.text()).toContain('espera el pago en OXXO');
        expect(w.find('svg[ref], canvas').exists()).toBe(false);
        expect(w.text()).not.toMatch(/referencia de pago|código de barras|7-Eleven|simular/i);
        expect(w.find('a[data-to*="FichaOxxo"]').exists()).toBe(true);
    });

    it('fallida y cancelada se distinguen y ofrecen reintentar sin cobro', async () => {
        let w = await montar(ConfirmacionCompra, ORDEN({ estatus_pago: 'fallido' }));
        expect(w.text()).toContain('El pago no se pudo procesar');
        expect(w.text()).toContain('No se realizó ningún cargo');
        expect(w.text()).toContain('Intentar de nuevo');

        w = await montar(ConfirmacionCompra, ORDEN({ estatus_pago: 'cancelado' }));
        expect(w.find('[data-testid="estado"]').attributes('data-estado')).toBe('cancelada');
        expect(w.text()).toContain('Esta orden se canceló');
        expect(w.text()).toContain('Elegir asientos de nuevo');
    });

    it('si la orden no existe lo dice como alerta', async () => {
        api.get.mockRejectedValue(Object.assign(new Error('Orden no encontrada.'), { status: 404 }));
        const w = mount(ConfirmacionCompra, { global: { stubs } });
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toBe('Orden no encontrada.');
    });

    it('no hay botón para simular pagos ni emojis de relleno', async () => {
        const t = (await montar(ConfirmacionCompra, ORDEN({ estatus_pago: 'pendiente', metodo_pago: 'oxxo', entorno_pruebas: true }))).text();
        expect(t).not.toMatch(/simular|sandbox/i);
        expect(t).not.toMatch(/[\u{1F300}-\u{1FAFF}]/u);
    });
});

describe('FichaOxxo', () => {
    beforeEach(() => vi.clearAllMocks());

    it('pendiente OXXO: monto, vencimiento a 24 h y pasos honestos (la referencia es la de Mercado Pago)', async () => {
        const w = await montar(FichaOxxo, ORDEN({ estatus_pago: 'pendiente', metodo_pago: 'oxxo' }));
        expect(w.find('[data-testid="monto"]').text()).toBe('$634.00 MXN');
        expect(w.text()).toContain('Mercado Pago');
        expect(w.text()).toMatch(/no el folio de KikiiTick/);
        expect(w.text()).not.toMatch(/código de barras|referencia de 14|7-Eleven|comisión fija/i);
        expect(w.find('svg[ref]').exists()).toBe(false);
    });

    it('una orden ya pagada o cancelada no ofrece pagar en efectivo', async () => {
        let w = await montar(FichaOxxo, ORDEN());
        expect(w.find('[data-testid="estado"]').text()).toMatch(/ya está pagada/);
        w = await montar(FichaOxxo, ORDEN({ estatus_pago: 'cancelado' }));
        expect(w.find('[data-testid="estado"]').text()).toMatch(/se canceló/);
    });
});
