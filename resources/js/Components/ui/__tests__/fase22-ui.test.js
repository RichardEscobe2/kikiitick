import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn() };
vi.mock('../../../composables/useApi', () => ({ useApi: () => api }));

import { useNotificaciones } from '../../../composables/useNotificaciones';
import FirmaCanvas from '../FirmaCanvas.vue';
import InputMoneda from '../InputMoneda.vue';
import NotificacionesMenu from '../NotificacionesMenu.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' } };

describe('InputMoneda', () => {
    const montar = (inicial = null) => {
        const valor = ref(inicial);
        const w = mount({ components: { InputMoneda }, setup: () => ({ valor }), template: '<InputMoneda v-model="valor" id="m" />' });

        return { w, valor };
    };

    it('muestra el separador de miles mientras se escribe y emite solo el número limpio', async () => {
        const { w, valor } = montar();
        const input = w.find('input');
        await input.setValue('150000');
        expect(input.element.value).toBe('150,000');
        expect(valor.value).toBe(150000);
        await input.setValue('1234567.5');
        expect(input.element.value).toBe('1,234,567.5');
        expect(valor.value).toBe(1234567.5);
    });

    it('acepta un valor pegado con símbolo y comas, y limita a 2 decimales', async () => {
        const { w, valor } = montar();
        await w.find('input').setValue('$ 12,500.789');
        expect(w.find('input').element.value).toBe('12,500.78');
        expect(valor.value).toBe(12500.78);
    });

    it('ignora letras, vacío es null, y refleja un cambio hecho desde fuera', async () => {
        const { w, valor } = montar(2000);
        expect(w.find('input').element.value).toBe('2,000');
        await w.find('input').setValue('abc');
        expect(valor.value).toBeNull();
        valor.value = 99000;
        await nextTick();
        expect(w.find('input').element.value).toBe('99,000');
    });

    it('al salir completa los decimales y pasa los atributos al input', async () => {
        const { w } = montar();
        const input = w.find('input');
        await input.setValue('150000.5');
        await input.trigger('blur');
        expect(input.element.value).toBe('150,000.50');
        expect(input.attributes('id')).toBe('m');
        expect(input.attributes('inputmode')).toBe('decimal');
        expect(w.text()).toContain('MXN');
    });
});

describe('FirmaCanvas', () => {
    beforeEach(() => {
        // jsdom no implementa canvas: se dobla lo mínimo que usa el componente.
        const ctx = new Proxy({}, { get: (_, k) => (k === 'canvas' ? {} : vi.fn()), set: () => true });
        HTMLCanvasElement.prototype.getContext = vi.fn(() => ctx);
        HTMLCanvasElement.prototype.toBlob = vi.fn((cb) => cb(new Blob(['png'], { type: 'image/png' })));
        HTMLCanvasElement.prototype.setPointerCapture = vi.fn();
    });

    const trazar = async (w, puntos) => {
        const c = w.find('[data-testid="lienzo-firma"]');
        c.element.getBoundingClientRect = () => ({ left: 0, top: 0, width: 300, height: 180 });
        await c.trigger('pointerdown', { clientX: puntos[0][0], clientY: puntos[0][1], pointerId: 1 });
        for (const [x, y] of puntos.slice(1)) await c.trigger('pointermove', { clientX: x, clientY: y, pointerId: 1 });
        await c.trigger('pointerup', { pointerId: 1 });
    };

    it('empieza sin firma y un trazo suficiente la activa (y avisa)', async () => {
        const w = mount(FirmaCanvas);
        expect(w.text()).toContain('Aún sin firma');
        await trazar(w, [[10, 50], [60, 80], [120, 40], [180, 90]]);
        expect(w.text()).toContain('Firma lista');
        expect(w.emitted('cambio').at(-1)).toEqual([true]);
    });

    it('un toque suelto no cuenta como firma; borrar y deshacer la quitan', async () => {
        const w = mount(FirmaCanvas);
        await trazar(w, [[10, 10], [12, 11]]);
        expect(w.text()).toContain('Aún sin firma');
        await trazar(w, [[10, 50], [90, 80], [200, 40]]);
        expect(w.text()).toContain('Firma lista');
        await w.find('[data-testid="firma-deshacer"]').trigger('click');
        await w.find('[data-testid="firma-borrar"]').trigger('click');
        expect(w.text()).toContain('Aún sin firma');
    });

    it('«Escribir mi nombre» es una alternativa accesible a trazar', async () => {
        const w = mount(FirmaCanvas);
        await w.find('[data-testid="firma-escribir"]').trigger('click');
        expect(w.find('[data-testid="firma-nombre"]').exists()).toBe(true);
        expect(w.text()).toContain('Aún sin firma');
        await w.find('[data-testid="firma-nombre"]').setValue('Ana López');
        expect(w.text()).toContain('Firma lista');
        await w.find('[data-testid="firma-trazar"]').trigger('click');
        expect(w.find('[data-testid="firma-nombre"]').exists()).toBe(false);
    });

    it('exporta un PNG y el lienzo es accesible (rol imagen con etiqueta, sin scroll al firmar)', async () => {
        const w = mount(FirmaCanvas);
        const blob = await w.vm.exportarPng();
        expect(blob.type).toBe('image/png');
        const lienzo = w.find('[data-testid="lienzo-firma"]');
        expect(lienzo.attributes('role')).toBe('img');
        expect(lienzo.attributes('aria-label')).toContain('Área de firma');
        expect(lienzo.classes()).toContain('touch-none');
    });
});

describe('NotificacionesMenu (campana)', () => {
    const DATOS = { data: [
        { id: 'a', tipo: 'cotizacion_lista', titulo: 'Tu cotización está lista', mensaje: 'Ya puedes aceptarla.', url: '/mis-solicitudes/5', leida: false, creada_en: '2026-11-22T10:00:00Z' },
        { id: 'b', tipo: 'documento_rechazado', titulo: 'Te devolvimos tu documento', mensaje: 'Motivo: ilegible', url: '/mis-solicitudes/5', leida: true, creada_en: '2026-11-21T10:00:00Z' },
    ], no_leidas: 1 };

    beforeEach(() => {
        vi.clearAllMocks();
        api.get.mockResolvedValue(DATOS);
        api.post.mockResolvedValue({ no_leidas: 0 });
    });

    const montar = async () => {
        const w = mount(NotificacionesMenu, { global: { stubs }, attachTo: document.body });
        await flushPromises();

        return w;
    };

    it('consulta al montar, muestra el contador y anuncia las no leídas', async () => {
        const w = await montar();
        expect(api.get).toHaveBeenCalledWith('/api/notificaciones', { silencioso: true });
        expect(w.find('[data-testid="contador-notificaciones"]').text()).toBe('1');
        expect(w.find('button[aria-haspopup="menu"]').attributes('aria-label')).toBe('Notificaciones, 1 sin leer');
        expect(w.find('[data-testid="anuncio-notificaciones"]').text()).toContain('1 notificaciones sin leer');
        w.unmount();
    });

    it('abre el menú con las notificaciones y marca como leída al elegir una', async () => {
        const w = await montar();
        await w.find('button[aria-haspopup="menu"]').trigger('click');
        const filas = w.findAll('[data-testid="notificacion"]');
        expect(filas).toHaveLength(2);
        expect(filas[0].text()).toContain('Tu cotización está lista');
        expect(filas[0].attributes('data-leida')).toBe('false');
        expect(filas[0].attributes('href')).toBe('/mis-solicitudes/5');
        await filas[0].trigger('click');
        expect(api.post).toHaveBeenCalledWith('/api/notificaciones/a/leida', {}, { silencioso: true });
        w.unmount();
    });

    it('«Marcar todas como leídas» limpia el contador', async () => {
        const w = await montar();
        await w.find('button[aria-haspopup="menu"]').trigger('click');
        await w.find('[data-testid="leer-todas"]').trigger('click');
        expect(api.post).toHaveBeenCalledWith('/api/notificaciones/leer-todas', {}, { silencioso: true });
        expect(w.find('[data-testid="contador-notificaciones"]').exists()).toBe(false);
        w.unmount();
    });

    it('sin notificaciones muestra el estado vacío y una falla de red nunca rompe la pantalla', async () => {
        api.get.mockResolvedValue({ data: [], no_leidas: 0 });
        let w = await montar();
        await w.find('button[aria-haspopup="menu"]').trigger('click');
        expect(w.find('[data-testid="sin-notificaciones"]').text()).toBe('No tienes notificaciones.');
        w.unmount();

        api.get.mockRejectedValue(new Error('red'));
        w = await montar();
        expect(w.find('button[aria-haspopup="menu"]').exists()).toBe(true);
        w.unmount();
    });
});

describe('useNotificaciones', () => {
    beforeEach(() => { vi.clearAllMocks(); vi.useFakeTimers(); api.get.mockResolvedValue({ data: [], no_leidas: 2 }); });

    it('consulta cada 60 s mientras la pestaña está visible y se detiene al irse el último consumidor', async () => {
        const n = useNotificaciones(api);
        n.iniciar();
        await vi.advanceTimersByTimeAsync(0);
        expect(api.get).toHaveBeenCalledTimes(1);
        await vi.advanceTimersByTimeAsync(60_000);
        expect(api.get).toHaveBeenCalledTimes(2);
        n.detener();
        await vi.advanceTimersByTimeAsync(180_000);
        expect(api.get).toHaveBeenCalledTimes(2);
        expect(n.noLeidas.value).toBe(0);
        vi.useRealTimers();
    });
});
