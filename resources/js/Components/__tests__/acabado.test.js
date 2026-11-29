import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Esqueleto from '../ui/Esqueleto.vue';

describe('Esqueletos de carga', () => {
    afterEach(() => { delete window.matchMedia; });

    it('en escritorio mantiene el texto salvo que se pida «siempre»', () => {
        expect(mount(Esqueleto, { props: { texto: 'Cargando…' } }).find('[data-testid="esqueleto"]').exists()).toBe(false);
        const w = mount(Esqueleto, { props: { texto: 'Cargando…', tipo: 'tarjetas', siempre: true } });
        expect(w.find('[data-testid="esqueleto"]').text()).toBe('Cargando…');
        expect(w.findAll('.brillo').length).toBeGreaterThan(5);
        expect(w.find('[aria-hidden="true"] .grid').classes()).toContain('lg:grid-cols-3');
    });

    it.each(['lista', 'tarjetas', 'detalle', 'mapa', 'panel'])('«%s» tiene siluetas con brillo y texto accesible', (tipo) => {
        window.matchMedia = vi.fn(() => ({ matches: true }));
        const w = mount(Esqueleto, { props: { texto: 'Cargando…', tipo } });
        expect(w.find('[role="status"] .sr-only').text()).toBe('Cargando…');
        expect(w.findAll('.brillo').length).toBeGreaterThan(0);
    });
});

describe('Precarga de pantallas', () => {
    it('pide cada módulo una sola vez y respeta el ahorro de datos', async () => {
        vi.resetModules();
        const idle = vi.fn();
        window.requestIdleCallback = idle;
        Object.defineProperty(navigator, 'connection', { configurable: true, value: { saveData: true } });
        const { precargar, precargarEnReposo } = await import('../../utils/precarga');
        precargarEnReposo('evento');
        expect(idle).not.toHaveBeenCalled();
        Object.defineProperty(navigator, 'connection', { configurable: true, value: undefined });
        precargarEnReposo('evento');
        expect(idle).toHaveBeenCalledTimes(1);
        expect(() => { precargar('no-existe'); }).not.toThrow();
        delete window.requestIdleCallback;
    });
});
