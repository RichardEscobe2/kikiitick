import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
const push = vi.fn();
const replace = vi.fn();
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '7' }, query: {} }), useRouter: () => ({ push, replace }) }));

import { useReserva } from '../../composables/useReserva';
import EventoCheckout from '../EventoCheckout.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a :data-to="typeof to === \'string\' ? to : \'\'"><slot /></a>' } };
const MAPA = { evento: { id: 7, titulo: 'Torneo Estelar', fecha_hora: '2030-12-12T20:00:00', comision_por_boleto: 12 }, teatro: { nombre: 'Arena Neza' } };
const ASIENTOS = [
    { id: 1, etiqueta: 'A1', nombre_zona: 'Ring', precio_base: 300, comision: 17 },
    { id: 2, etiqueta: 'A2', nombre_zona: 'Ring', precio_base: 300, comision: 17 },
];

async function montar({ fiscales = null } = {}) {
    api.get.mockImplementation(async (url) => (url.endsWith('/mapa') ? MAPA : { data: fiscales }));
    const w = mount(EventoCheckout, { global: { stubs } });
    await flushPromises();

    return w;
}

describe('EventoCheckout', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        sessionStorage.clear();
        useReserva().limpiar();
        useReserva().iniciar(7, ASIENTOS);
        vi.stubGlobal('location', { assign: vi.fn(), href: '' });
    });
    afterEach(() => vi.unstubAllGlobals());

    it('sin reserva vigente de este evento regresa al mapa', async () => {
        useReserva().limpiar();
        await montar();
        expect(replace).toHaveBeenCalledWith({ name: 'EventoLanding', params: { id: '7' } });
    });

    it('en una pestaña nueva (sin reserva local) la trae del servidor antes de rendirse y NO regresa al mapa', async () => {
        useReserva().limpiar();
        api.get.mockImplementation(async (url) => {
            if (url === '/api/boletos/reserva-activa') return { data: { evento_id: 7, evento_titulo: 'Torneo Estelar', asientos: ASIENTOS, segundos_restantes: 200 } };
            return url.endsWith('/mapa') ? MAPA : { data: null };
        });
        const w = mount(EventoCheckout, { global: { stubs } });
        await flushPromises();
        expect(replace).not.toHaveBeenCalled();
        expect(w.find('[data-testid="cantidad"]').text()).toBe('2');
        expect(w.find('[data-testid="total"]').text()).toBe('$634.00 MXN');
    });

    it('desglose exacto: subtotal, cargos por servicio (congelados por boleto) y total', async () => {
        const w = await montar();
        expect(w.find('[data-testid="cantidad"]').text()).toBe('2');
        expect(w.find('[data-testid="subtotal"]').text()).toBe('$600.00');
        expect(w.find('[data-testid="comisiones"]').text()).toBe('$34.00');
        expect(w.find('[data-testid="total"]').text()).toBe('$634.00 MXN');
        expect(w.text()).toContain('Torneo Estelar');
    });

    it('paga con tarjeta: crea la orden y redirige al init_point de Mercado Pago (sin formulario de tarjeta)', async () => {
        api.post.mockResolvedValue({ venta_id: 55, init_point: 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=abc' });
        const w = await montar();
        expect(w.find('input[type="text"], input[autocomplete^="cc-"]').exists()).toBe(false);
        expect(w.find('[data-testid="pagar"]').text()).toBe('Pagar con Mercado Pago');
        await w.find('[data-testid="pagar"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/boletos/comprar', { evento_id: 7, asiento_ids: [1, 2], metodo_pago: 'tarjeta', requiere_factura: false }, { silencioso: true });
        expect(window.location.assign).toHaveBeenCalledWith('https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=abc');
        expect(useReserva().reserva.asientos).toHaveLength(0);
    });

    it('OXXO usa el mismo flujo con metodo_pago oxxo', async () => {
        api.post.mockResolvedValue({ venta_id: 55, init_point: 'https://mp.test/x' });
        const w = await montar();
        await w.findAll('[role="radio"]')[1].trigger('click');
        expect(w.find('[data-testid="pagar"]').text()).toBe('Generar ficha de pago OXXO');
        await w.find('[data-testid="pagar"]').trigger('click');
        await flushPromises();
        expect(api.post.mock.calls[0][1].metodo_pago).toBe('oxxo');
    });

    it('requiere_factura: deshabilitado sin datos fiscales (con enlace al perfil) y se envía cuando los hay', async () => {
        let w = await montar({ fiscales: null });
        expect(w.find('input[type="checkbox"]').attributes('disabled')).toBeDefined();
        expect(w.find('a[data-to="/perfil/fiscales"]').exists()).toBe(true);

        api.post.mockResolvedValue({ venta_id: 1, init_point: 'https://mp.test/x' });
        w = await montar({ fiscales: { rfc: 'XAXX010101000' } });
        const check = w.find('input[type="checkbox"]');
        expect(check.attributes('disabled')).toBeUndefined();
        await check.setValue(true);
        await w.find('[data-testid="pagar"]').trigger('click');
        await flushPromises();
        expect(api.post.mock.calls[0][1].requiere_factura).toBe(true);
    });

    it('si Mercado Pago no responde (502) muestra el mensaje y conserva la reserva para reintentar', async () => {
        api.post.mockRejectedValue(Object.assign(new Error('Tu orden fue creada, pero no se pudo iniciar el pago en línea. Intenta de nuevo en unos segundos.'), { status: 502 }));
        const w = await montar();
        await w.find('[data-testid="pagar"]').trigger('click');
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('no se pudo iniciar el pago');
        expect(useReserva().reserva.asientos).toHaveLength(2);
        expect(w.find('[data-testid="pagar"]').attributes('disabled')).toBeUndefined();
        expect(window.location.assign).not.toHaveBeenCalled();
    });

    it('mientras procesa no permite pagar dos veces', async () => {
        let resolver;
        api.post.mockReturnValue(new Promise((r) => { resolver = r; }));
        const w = await montar();
        await w.find('[data-testid="pagar"]').trigger('click');
        expect(w.find('[data-testid="pagar"]').attributes('disabled')).toBeDefined();
        resolver({ venta_id: 1, init_point: 'https://mp.test/x' });
        await flushPromises();
    });

    it('al vencer la reserva vuelve al evento avisando que expiró', async () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2030-01-01T10:00:00Z'));
        useReserva().limpiar();
        useReserva().iniciar(7, ASIENTOS);
        await montar();
        vi.advanceTimersByTime(301000);
        await flushPromises();
        expect(replace).toHaveBeenCalledWith({ name: 'EventoLanding', params: { id: '7' }, query: { expirada: '1' } });
        vi.useRealTimers();
    });

    it('no inventa garantías (sin PCI, 3D Secure, SPEI, Wallet ni reembolso)', async () => {
        expect((await montar()).text()).not.toMatch(/PCI|3D Secure|SPEI|wallet|reembolso|profeco|meses sin intereses/i);
    });
});

describe('Pago en móvil: todo en una pantalla', () => {
    beforeEach(() => {
        vi.clearAllMocks(); sessionStorage.clear(); useReserva().limpiar(); useReserva().iniciar(7, ASIENTOS);
        vi.stubGlobal('location', { assign: vi.fn(), href: '' });
        window.matchMedia = vi.fn(() => ({ matches: true }));
    });
    afterEach(() => { vi.unstubAllGlobals(); delete window.matchMedia; document.body.innerHTML = ''; });
    const hoja = () => document.querySelector('[role="dialog"]');

    it('pedido en una tarjeta con los boletos plegados, sin enlaces repetidos', async () => {
        const w = await montar();
        expect(w.find('[data-testid="pedido"]').text()).toContain('Torneo Estelar');
        expect(w.find('[data-testid="cantidad"]').text()).toBe('2');
        expect(w.find('#boletos-pedido').exists()).toBe(false);
        expect(w.text()).not.toContain('Volver al evento');
        await w.find('[data-testid="ver-detalle"]').trigger('click');
        expect(w.findAll('#boletos-pedido li').map((l) => l.text())).toEqual([expect.stringContaining('A1'), expect.stringContaining('A2')]);
        expect(w.find('[data-testid="ver-detalle"]').attributes('aria-expanded')).toBe('true');
    });

    it('métodos lado a lado y el total en la barra fija; OXXO se envía como oxxo', async () => {
        api.post.mockResolvedValue({ venta_id: 1, init_point: 'https://mp.test/x' });
        const w = await montar();
        expect(w.findAll('[data-metodo]').map((m) => m.attributes('data-metodo'))).toEqual(['tarjeta', 'oxxo']);
        expect(w.find('[data-testid="barra-accion"] [data-testid="total"]').text()).toBe('$634.00 MXN');
        await w.find('[data-metodo="oxxo"]').trigger('click');
        await w.find('[data-testid="pagar"]').trigger('click');
        await flushPromises();
        expect(api.post.mock.calls[0][1]).toMatchObject({ metodo_pago: 'oxxo', requiere_factura: false });
    });

    it('con RFC configurado lo muestra y marca la factura sin abrir nada', async () => {
        api.post.mockResolvedValue({ venta_id: 1, init_point: 'https://mp.test/x' });
        const w = await montar({ fiscales: { rfc: 'XAXX010101000' } });
        expect(w.find('[data-testid="rfc-configurado"]').text()).toBe('RFC XAXX010101000');
        await w.find('[data-testid="requiere-factura"]').setValue(true);
        expect(hoja()).toBeNull();
        await w.find('[data-testid="pagar"]').trigger('click');
        await flushPromises();
        expect(api.post.mock.calls[0][1].requiere_factura).toBe(true);
    });

    it('sin datos fiscales los captura en una hoja; cerrarla sin guardar deja la factura sin marcar', async () => {
        const w = await montar({ fiscales: null });
        expect(w.find('[data-testid="rfc-configurado"]').text()).toBe('Sin datos fiscales');
        const casilla = w.find('[data-testid="requiere-factura"]');
        await casilla.setValue(true);
        await flushPromises();
        expect(hoja().textContent).toContain('Datos para tu factura');
        hoja().querySelector('button[aria-label="Cerrar"]').click();
        await flushPromises();
        expect(hoja()).toBeNull();
        expect(casilla.element.checked).toBe(false);
        expect(useReserva().reserva.asientos).toHaveLength(2);
    });

    it('el desglose va en una hoja', async () => {
        const w = await montar();
        await w.find('[data-testid="ver-desglose"]').trigger('click');
        expect(hoja().querySelector('[data-testid="subtotal"]').textContent).toBe('$600.00');
        expect(hoja().querySelector('[data-testid="comisiones"]').textContent).toBe('$34.00');
    });
});
