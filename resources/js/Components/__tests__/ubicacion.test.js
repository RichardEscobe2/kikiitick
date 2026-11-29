import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SelectorUbicacion from '../movil/SelectorUbicacion.vue';
import { CLAVE_CIUDAD, ESPERA_GPS_MS, useUbicacion } from '../../composables/useUbicacion';
import { ciudadMasCercana, coordenadasDe } from '../../utils/ciudades';

const EVENTOS = [{ teatro_ciudad: 'Texcoco' }, { teatro_ciudad: 'Texcoco' }, { teatro_ciudad: 'Ciudad de México' }, { teatro_ciudad: null }];
const gps = (impl) => Object.defineProperty(navigator, 'geolocation', { configurable: true, value: impl ? { getCurrentPosition: impl } : undefined });
const en = (latitude, longitude) => (ok) => ok({ coords: { latitude, longitude } });

describe('ciudades', () => {
    it('reconoce acentos, alias y «Ciudad, Estado»; lo desconocido no tiene coordenadas', () => {
        expect(coordenadasDe('Nezahualcóyotl')).toEqual(coordenadasDe('neza'));
        expect(coordenadasDe('Texcoco, Estado de México')).toEqual(coordenadasDe('TEXCOCO'));
        expect(coordenadasDe('Villa Inventada')).toBeNull();
        expect(ciudadMasCercana([19.51, -98.88], ['Villa Inventada', 'Ciudad de México', 'Texcoco']).ciudad).toBe('Texcoco');
        expect(ciudadMasCercana([19.51, -98.88], ['Villa Inventada'])).toBeNull();
    });
});

describe('Ubicación en la cabecera', () => {
    const u = useUbicacion();

    beforeEach(() => { localStorage.clear(); u.elegir(''); u.publicarEventos(EVENTOS); document.body.innerHTML = ''; });
    afterEach(() => { vi.useRealTimers(); gps(null); });

    const abrir = async () => {
        const w = mount(SelectorUbicacion, { attachTo: document.body });
        await w.find('[data-testid="selector-ubicacion"]').trigger('click');

        return w;
    };
    const filas = () => [...document.querySelectorAll('[data-ciudad]')].map((b) => [...b.querySelectorAll('span')].map((s) => s.textContent.trim()).join(' '));
    const pulsar = async (selector) => { document.querySelector(selector).click(); await flushPromises(); };

    it('lista «Todas las ciudades» y las sedes con su conteo, y recuerda la elegida', async () => {
        const w = await abrir();
        expect(w.find('[data-testid="ciudad-activa"]').text()).toBe('Todas las ciudades');
        expect(filas()).toEqual(['Todas las ciudades 4 eventos', 'Ciudad de México 1 evento', 'Texcoco 2 eventos']);

        await pulsar('[data-ciudad="Texcoco"]');
        expect(w.find('[data-testid="ciudad-activa"]').text()).toBe('Texcoco');
        expect(localStorage.getItem(CLAVE_CIUDAD)).toBe('Texcoco');
        expect(document.querySelector('[role="dialog"]')).toBeNull();
        w.unmount();
    });

    it('una ciudad recordada sin eventos vuelve a «Todas»; una lista vacía no la borra', () => {
        u.elegir('Toluca');
        u.publicarEventos([]);
        expect(u.ciudad.value).toBe('Toluca');
        u.publicarEventos(EVENTOS);
        expect(u.ciudad.value).toBe('');
        expect(localStorage.getItem(CLAVE_CIUDAD)).toBeNull();
    });

    it('con GPS elige la sede más cercana', async () => {
        gps(en(19.52, -98.87));
        const w = await abrir();
        await pulsar('[data-testid="usar-ubicacion"]');
        expect(u.ciudad.value).toBe('Texcoco');
        expect(document.querySelector('[data-testid="aviso-ubicacion"]').textContent).toContain('Texcoco');
        w.unmount();
    });

    it.each([
        ['permiso negado', (ok, error) => error({ code: 1 }), /no hay permiso/i],
        ['posición no disponible', (ok, error) => error({ code: 2 }), /no pudimos obtener/i],
        ['sin eventos cerca', en(32.5, -117.0), /no encontramos eventos cerca/i],
        ['sin soporte', null, /no pudimos obtener/i],
    ])('%s: avisa sin cambiar la selección', async (_, impl, mensaje) => {
        gps(impl);
        const w = await abrir();
        await pulsar('[data-testid="usar-ubicacion"]');
        expect(document.querySelector('[data-testid="aviso-ubicacion"]').textContent).toMatch(mensaje);
        expect(u.ciudad.value).toBe('');
        expect(filas()).toHaveLength(3);
        w.unmount();
    });

    it('si el WebView nunca responde, deja de esperar', async () => {
        vi.useFakeTimers();
        gps(() => {});
        const promesa = u.detectar();
        await vi.advanceTimersByTimeAsync(ESPERA_GPS_MS);
        await expect(promesa).resolves.toMatchObject({ ok: false });
    });
});
