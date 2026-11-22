import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: {}, query: {} }), useRouter: () => ({ push: vi.fn() }) }));

import { diferenciaDe, hoyISO, useCorteCaja } from '../../composables/useCorteCaja';
import { useVentasHoy } from '../../composables/useVentasHoy';
import CorteCaja from '../organizador/CorteCaja.vue';
import MisVentas from '../pos/MisVentas.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' }, teleport: true };
beforeEach(() => { vi.clearAllMocks(); document.body.innerHTML = ''; });

const RESUMEN = { fecha: '2030-05-01', ordenes: 2, boletos: 3, total: 900, efectivo: 600, tarjeta: 300, cuadra: true, ventas: [
    { folio: 'KT-000001', hora: '10:15', evento: 'Rock en la Arena', boletos: 2, metodo_pago: 'efectivo', total: 600 },
    { folio: 'KT-000002', hora: '11:40', evento: 'Rock en la Arena', boletos: 1, metodo_pago: 'tarjeta_fisica', total: 300 },
] };

describe('MisVentas (RF-30)', () => {
    it('muestra total, efectivo, terminal y boletos, y el detalle cronológico, sin acciones destructivas', async () => {
        api.get.mockResolvedValue(RESUMEN);
        const w = mount(MisVentas, { global: { stubs } });
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/pos/mis-ventas-hoy', { silencioso: true });
        const t = w.find('[data-testid="resumen-caja"]').text();
        expect(t).toContain('$900.00');
        expect(t).toContain('$600.00');
        expect(t).toContain('$300.00');
        expect(w.findAll('[data-testid="venta-dia"]')).toHaveLength(2);
        expect(w.text()).toContain('Volver a vender');
        expect(w.findAll('button').map((b) => b.text())).toEqual(['Actualizar']);   // solo lectura: ningún botón de editar o borrar
        expect(w.find('[data-testid="no-cuadra"]').exists()).toBe(false);
    });

    it('sin ventas invita a vender; con error permite reintentar; si no cuadra lo avisa', async () => {
        api.get.mockResolvedValue({ ...RESUMEN, ordenes: 0, boletos: 0, total: 0, efectivo: 0, tarjeta: 0, ventas: [] });
        let w = mount(MisVentas, { global: { stubs } });
        await flushPromises();
        expect(w.text()).toContain('Aún no registras ventas hoy');

        api.get.mockRejectedValue(new Error('Sin conexión'));
        w = mount(MisVentas, { global: { stubs } });
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('Sin conexión');
        api.get.mockResolvedValue(RESUMEN);
        await w.findAll('button').find((b) => b.text() === 'Reintentar').trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="resumen-caja"]').exists()).toBe(true);

        api.get.mockResolvedValue({ ...RESUMEN, cuadra: false });
        w = mount(MisVentas, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="no-cuadra"]').exists()).toBe(true);
    });

    it('useVentasHoy deriva vacío y cuadra sin lógica en la plantilla', async () => {
        api.get.mockResolvedValue({ ...RESUMEN, ordenes: 0 });
        const v = useVentasHoy(api);
        await v.actualizar();
        expect(v.vacio.value).toBe(true);
        expect(v.cuadra.value).toBe(true);
    });
});

describe('Corte de caja (RF-31 / RN-29)', () => {
    const CAJERO = { taquilla_id: 1, vendedor_id: 7, nombre: 'Luis Cajero', ventas: 2, boletos: 3, total: 900, efectivo: 600, tarjeta: 300, corte: null };
    const DIA = (cajero = CAJERO) => ({ dia: { fecha: hoyISO(), taquillas: [{ taquilla_id: 1, nombre: 'Caja 1', recinto: 'Arena Norte', cajeros: [cajero], totales: { ventas: 2, boletos: 3, total: 900, efectivo: 600, tarjeta: 300 } }], totales: { ventas: 2, boletos: 3, total: 900, efectivo: 600, tarjeta: 300 } }, historial: { data: [], total: 0 } });

    it('la diferencia se calcula con signo: sobrante, faltante o cuadrada', () => {
        expect(diferenciaDe(550, 600)).toBe(-50);
        expect(diferenciaDe(650.5, 600)).toBe(50.5);
        expect(diferenciaDe(600, 600)).toBe(0);
        expect(diferenciaDe(null, 600)).toBeNull();
    });

    it('muestra el consolidado y la diferencia en texto al capturar el efectivo contado', async () => {
        api.get.mockResolvedValue(DIA());
        const w = mount(CorteCaja, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="totales-dia"]').text()).toContain('$900.00');
        expect(w.find('[data-testid="efectivo-esperado"]').text()).toContain('$600.00');
        expect(w.find('[data-testid="cerrar-corte"]').attributes('disabled')).toBeDefined();   // sin contado no se cierra
        await w.find('[data-testid="efectivo-contado"]').setValue('550');
        await flushPromises();
        expect(w.find('[data-testid="diferencia"]').text()).toBe('Faltante de $50.00');
        await w.find('[data-testid="efectivo-contado"]').setValue('600');
        await flushPromises();
        expect(w.find('[data-testid="diferencia"]').text()).toBe('Caja cuadrada');
    });

    it('cierra el corte con confirmación y envía solo lo que captura el organizador', async () => {
        api.get.mockResolvedValue(DIA());
        api.post.mockResolvedValue({ corte: {} });
        const w = mount(CorteCaja, { global: { stubs }, attachTo: document.body });
        await flushPromises();
        await w.find('[data-testid="efectivo-contado"]').setValue('600');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).not.toHaveBeenCalled();   // primero la confirmación
        const dialogo = document.querySelector('[role="dialog"]');
        expect(dialogo.textContent).toContain('Un corte cerrado no se puede editar ni borrar');
        api.get.mockResolvedValue(DIA({ ...CAJERO, corte: { diferencia: 0, efectivo_contado: 600, observaciones: null } }));
        [...dialogo.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cerrar corte').click();
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/organizador/cortes-taquilla', { fecha: hoyISO(), taquilla_id: 1, vendedor_id: 7, efectivo_contado: 600, observaciones: undefined }, { silencioso: true });
        expect(w.find('[data-testid="corte-cerrado"]').exists()).toBe(true);
        expect(w.find('[data-testid="cerrar-corte"]').exists()).toBe(false);   // inmutable: sin captura ni botón
    });

    it('sin ventas ese día muestra el estado vacío y el historial; useCorteCaja expone esHoy', async () => {
        api.get.mockResolvedValue({ dia: { fecha: hoyISO(), taquillas: [], totales: {} }, historial: { data: [{ id: 1, fecha: '2030-04-30', taquilla: 'Caja 1', cajero: 'Luis', efectivo_sistema: 600, efectivo_contado: 550, diferencia: -50 }], total: 1 } });
        const w = mount(CorteCaja, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="sin-ventas"]').exists()).toBe(true);
        expect(w.find('[data-testid="corte-historial"]').text()).toContain('Faltante');
        expect(useCorteCaja(api).esHoy.value).toBe(true);
    });
});
