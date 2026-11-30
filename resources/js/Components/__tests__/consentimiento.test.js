import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const ruta = vi.hoisted(() => ({ meta: {} }));
vi.mock('vue-router', () => ({ useRoute: () => ruta }));

const CLAVE = 'kikiitick_cookie_consent';
let montado = null;

/** El estado es de módulo: cada prueba lo carga de nuevo con su propio almacenamiento y puente. */
async function cargar({ guardado = null, puente, props = {} } = {}) {
    vi.resetModules();
    if (guardado) localStorage.setItem(CLAVE, JSON.stringify(guardado));
    if (puente) window.KikiiTickNative = puente;
    const c = await import('../../composables/useConsentimiento');
    const Banner = (await import('../privacidad/CookieConsentBanner.vue')).default;
    c.sincronizarConApp();
    montado = mount(Banner, { props, attachTo: document.body, global: { stubs: { 'router-link': true } } });
    await flushPromises();

    return { c, w: montado, guardado: () => JSON.parse(localStorage.getItem(CLAVE)) };
}
const q = (s) => document.querySelector(s);
const pulsar = async (s) => { q(s).click(); await flushPromises(); };

describe('Consentimiento de privacidad y cookies', () => {
    beforeEach(() => { localStorage.clear(); ruta.meta = {}; });
    afterEach(() => { montado?.unmount(); montado = null; document.body.innerHTML = ''; delete window.KikiiTickNative; delete window.matchMedia; });

    it('sin decisión muestra las tres acciones y no bloquea (no es un diálogo)', async () => {
        const { w } = await cargar();
        const aviso = w.find('[data-testid="aviso-cookies"]');
        expect(aviso.text()).toContain('Aviso de privacidad y cookies');
        expect(aviso.findAll('button').map((b) => b.text())).toEqual(['Solo esenciales', 'Aceptar todas', 'Configurar']);
        expect(q('[role="dialog"]')).toBeNull();
    });

    it.each([
        ['cookies-todas', true, true], ['cookies-esenciales', false, false],
    ])('«%s» se guarda y el aviso no vuelve', async (boton, preferencias, analitica) => {
        const { w, guardado } = await cargar();
        await pulsar(`[data-testid="${boton}"]`);
        expect(guardado()).toMatchObject({ preferencias, analitica, origen: 'web' });
        expect(w.find('[data-testid="aviso-cookies"]').exists()).toBe(false);
        montado.unmount();
        expect((await cargar()).w.find('[data-testid="aviso-cookies"]').exists()).toBe(false);
    });

    it('«Configurar» abre interruptores; las esenciales no se pueden apagar y nada viene preactivado', async () => {
        const { guardado } = await cargar();
        await pulsar('[data-testid="cookies-configurar"]');
        const hoja = q('[data-testid="preferencias-cookies"]');
        expect(hoja.textContent).toContain('Siempre activas');
        expect(hoja.textContent).toContain('Hoy KikiiTick no usa herramientas de analítica');
        expect([...hoja.querySelectorAll('[role="switch"]')].map((s) => [s.dataset.opcion, s.getAttribute('aria-checked')])).toEqual([['preferencias', 'false'], ['analitica', 'false']]);
        await pulsar('[data-opcion="preferencias"]');
        await pulsar('[data-testid="cookies-guardar"]');
        expect(guardado()).toMatchObject({ preferencias: true, analitica: false });
        expect(q('[role="dialog"]')).toBeNull();
    });

    it('se puede reabrir con la decisión anterior marcada', async () => {
        const { c } = await cargar({ guardado: { preferencias: true, analitica: false } });
        c.useConsentimiento().configurar();
        await flushPromises();
        expect(q('[data-opcion="preferencias"]').getAttribute('aria-checked')).toBe('true');
    });

    it('en móvil va sobre la barra inferior, y arriba donde hay barra de compra', async () => {
        window.matchMedia = vi.fn(() => ({ matches: true }));
        let { w } = await cargar();
        expect(w.find('[data-testid="aviso-cookies"]').classes().join(' ')).toContain('bottom-[calc(4.5rem');
        montado.unmount();
        ruta.meta = { sinBarra: true };
        ({ w } = await cargar());
        expect(w.find('[data-testid="aviso-cookies"]').classes()).toContain('top-16');
    });

    it('en acceso y registro desde el teléfono no flota: la tarjeta lo pinta debajo y la global cede su sitio', async () => {
        window.matchMedia = vi.fn(() => ({ matches: true }));
        ruta.meta = { avisoEnTarjeta: true };
        let { w } = await cargar();
        expect(w.find('[data-testid="aviso-cookies"]').exists()).toBe(false);
        montado.unmount();
        ({ w } = await cargar({ props: { enTarjeta: true } }));
        const clases = w.find('[data-testid="aviso-cookies"]').classes();
        expect(clases).not.toContain('fixed');
        expect(clases).toContain('mt-4');
    });

    it('en escritorio la tarjeta no lo duplica: sigue la tarjeta flotante', async () => {
        ruta.meta = { avisoEnTarjeta: true };
        let { w } = await cargar({ props: { enTarjeta: true } });
        expect(w.find('[data-testid="aviso-cookies"]').exists()).toBe(false);
        montado.unmount();
        ({ w } = await cargar());
        expect(w.find('[data-testid="aviso-cookies"]').classes()).toContain('fixed');
    });

    it('sin permiso de preferencias no se recuerda la ciudad y se borra la guardada', async () => {
        localStorage.setItem('kikiitick_selected_city', 'Texcoco');
        const { c } = await cargar();
        c.useConsentimiento().soloEsenciales();
        expect(localStorage.getItem('kikiitick_selected_city')).toBeNull();
        const { useUbicacion } = await import('../../composables/useUbicacion');
        useUbicacion().elegir('Neza');
        expect(useUbicacion().ciudad.value).toBe('Neza');
        expect(localStorage.getItem('kikiitick_selected_city')).toBeNull();
        c.useConsentimiento().aceptarTodas();
        useUbicacion().elegir('Texcoco');
        expect(localStorage.getItem('kikiitick_selected_city')).toBe('Texcoco');
    });

    it('sin permiso de preferencias la vista de la taquilla no se recuerda', async () => {
        const { c } = await cargar();
        c.useConsentimiento().soloEsenciales();
        const { useVistaGuardada } = await import('../../composables/useVistaGuardada');
        const vista = useVistaGuardada('kikiitick_pos_view');
        vista.value = 'cuadricula';
        await flushPromises();
        expect(localStorage.getItem('kikiitick_pos_view')).toBeNull();
    });

    it('en la app adopta la decisión nativa y no vuelve a preguntar', async () => {
        const { w, guardado } = await cargar({ puente: { consentimientoCookies: () => '{"preferencias":false,"analitica":false}' } });
        expect(w.find('[data-testid="aviso-cookies"]').exists()).toBe(false);
        expect(guardado()).toMatchObject({ preferencias: false, origen: 'app' });
    });

    it('en la app sin decidir tampoco pregunta la web; al decidir en la app se actualiza', async () => {
        let nativo = '';
        const { w, guardado } = await cargar({ puente: { consentimientoCookies: () => nativo } });
        expect(w.find('[data-testid="aviso-cookies"]').exists()).toBe(false);
        expect(guardado()).toBeNull();
        nativo = '{"preferencias":true,"analitica":true}';
        window.KikiiTickConsentimiento();
        expect(guardado()).toMatchObject({ preferencias: true, analitica: true });
    });

    it('un cambio hecho en la web vuelve a la app', async () => {
        const guardarConsentimiento = vi.fn();
        const { c } = await cargar({ puente: { consentimientoCookies: () => '{"preferencias":true,"analitica":true}', guardarConsentimiento } });
        c.useConsentimiento().soloEsenciales();
        expect(guardarConsentimiento).toHaveBeenCalledWith(false, false);
    });

    it('un dato corrupto se trata como «sin decidir» y la dirección no puede decidir por nadie', async () => {
        localStorage.setItem(CLAVE, 'no-es-json');
        window.history.replaceState({}, '', '/?cookie_consent=todas');
        const { w } = await cargar();
        expect(w.find('[data-testid="aviso-cookies"]').exists()).toBe(true);
        window.history.replaceState({}, '', '/');
    });
});

describe('Pedidos de la app sobre la ubicación', () => {
    afterEach(() => { localStorage.clear(); });

    it('KikiiTickElegirCiudad pide abrir el selector y KikiiTickUbicacion espera a que haya eventos', async () => {
        vi.resetModules();
        const gps = vi.fn((ok) => ok({ coords: { latitude: 19.51, longitude: -98.88 } }));
        Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: gps } });
        const u = (await import('../../composables/useUbicacion')).useUbicacion();
        window.KikiiTickElegirCiudad();
        expect(u.selectorPedido.value).toBe(true);
        window.KikiiTickUbicacion();
        expect(gps).not.toHaveBeenCalled();
        u.publicarEventos([{ teatro_ciudad: 'Texcoco' }]);
        await flushPromises();
        expect(u.ciudad.value).toBe('Texcoco');
        Object.defineProperty(navigator, 'geolocation', { configurable: true, value: undefined });
    });
});
