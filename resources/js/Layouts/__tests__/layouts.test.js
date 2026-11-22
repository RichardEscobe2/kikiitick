import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import { RouterView, createMemoryHistory, createRouter } from 'vue-router';

vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn().mockResolvedValue({}) } }));
vi.mock('../../router', () => ({ default: { push: vi.fn(), currentRoute: { value: { fullPath: '/' } } } }));

import axios from 'axios';
import { useAuth } from '../../composables/useAuth';
import { useReserva } from '../../composables/useReserva';
import BackofficeLayout from '../BackofficeLayout.vue';
import CheckoutLayout from '../CheckoutLayout.vue';
import OnboardingB2BLayout from '../OnboardingB2BLayout.vue';
import OperacionSitioLayout from '../OperacionSitioLayout.vue';
import PublicLayout from '../PublicLayout.vue';

const Hijo = { render: () => h('p', { id: 'hijo' }, 'contenido de la vista') };

/** Monta un layout como padre de una ruta de prueba con el `meta` indicado. */
async function montar(Layout, meta = {}, rol = 'cliente', extra = {}) {
    useAuth().user.value = rol ? { id: 1, nombre: 'Rodrigo Valdés', rol } : null;
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/', component: Layout, children: [{ path: 'prueba', component: Hijo, meta }] },
            { path: '/checkout/:id', name: 'EventoCheckout', component: Hijo },
        ],
    });
    router.push('/prueba');
    await router.isReady();
    const w = mount({ render: () => h(RouterView) }, {
        global: { plugins: [router], stubs: { RouterLink: false, RouterView: false, Navbar: true, Footer: true, BottomTabBar: true, ...extra } },
        attachTo: document.body,
    });
    await flushPromises();

    return w;
}

beforeEach(() => { sessionStorage.clear(); useReserva().limpiar(); });

describe('PublicLayout', () => {
    it('envuelve la vista con navbar, pie y barra inferior', async () => {
        const w = await montar(PublicLayout);
        expect(w.find('[data-layout="public"]').exists()).toBe(true);
        expect(w.find('#hijo').exists()).toBe(true);
        expect(w.find('navbar-stub').exists()).toBe(true);
        expect(w.find('footer-stub').exists()).toBe(true);
        expect(w.find('bottom-tab-bar-stub').exists()).toBe(true);
    });

    it('la vista vive dentro de <main> (un único landmark principal)', async () => {
        const w = await montar(PublicLayout);
        expect(w.findAll('main')).toHaveLength(1);
        expect(w.find('main #hijo').exists()).toBe(true);
    });
});

describe('Banner global de reserva activa (RF-21)', () => {
    const reservar = () => useReserva().iniciar(7, [{ id: 1, etiqueta: 'A1' }, { id: 2, etiqueta: 'A2' }], 'Torneo Estelar');

    it('sin reserva no aparece', async () => {
        expect((await montar(PublicLayout)).find('[data-testid="banner-reserva"]').exists()).toBe(false);
    });

    it('con reserva vigente aparece bajo el Navbar con la cantidad, el evento y el enlace al pago del evento reservado', async () => {
        reservar();
        const w = await montar(PublicLayout);
        const banner = w.find('[data-testid="banner-reserva"]');
        expect(banner.exists()).toBe(true);
        expect(w.html().indexOf('<navbar-stub')).toBeLessThan(w.html().indexOf('data-testid="banner-reserva"'));
        expect(banner.find('[data-testid="banner-texto"]').text()).toBe('Tienes 2 asientos apartados para Torneo Estelar');
        expect(banner.find('[data-testid="banner-continuar"]').attributes('href')).toBe('/checkout/7');
        expect(banner.find('[role="timer"]').exists()).toBe(true);
    });

    it('usa singular con un asiento y también aparece en el alta B2B', async () => {
        useReserva().iniciar(7, [{ id: 1, etiqueta: 'A1' }], 'Torneo Estelar');
        const w = await montar(OnboardingB2BLayout, { pasoSolicitud: 'datos' });
        expect(w.find('[data-testid="banner-texto"]').text()).toContain('1 asiento apartado');
    });

    it('un invitado no lo ve, y en las rutas del flujo de pago (meta.paso) tampoco', async () => {
        reservar();
        expect((await montar(PublicLayout, {}, null)).find('[data-testid="banner-reserva"]').exists()).toBe(false);
        expect((await montar(PublicLayout, { paso: 'pago' })).find('[data-testid="banner-reserva"]').exists()).toBe(false);
    });

    it('CheckoutLayout no lo monta (ya tiene el reloj completo)', async () => {
        reservar();
        expect((await montar(CheckoutLayout, { paso: 'pago', temporizador: true })).find('[data-testid="banner-reserva"]').exists()).toBe(false);
    });

    it('al vencer la reserva desaparece y avisa con un mensaje', async () => {
        vi.useFakeTimers();
        try {
            reservar();
            const w = await montar(PublicLayout);
            expect(w.find('[data-testid="banner-reserva"]').exists()).toBe(true);
            vi.advanceTimersByTime(301_000);
            await flushPromises();
            expect(w.find('[data-testid="banner-reserva"]').exists()).toBe(false);
            expect(useReserva().reserva.asientos).toHaveLength(0);
        } finally {
            vi.useRealTimers();
        }
    });
});

describe('CheckoutLayout', () => {
    beforeEach(() => { sessionStorage.clear(); useReserva().limpiar(); });

    it('muestra el progreso Asientos → Pago → Confirmación según meta.paso, bajo el Navbar corporativo', async () => {
        const w = await montar(CheckoutLayout, { paso: 'pago' });
        expect(w.find('[data-layout="checkout"]').exists()).toBe(true);
        expect(w.find('navbar-stub').exists()).toBe(true);
        expect(w.html().indexOf('<navbar-stub')).toBeLessThan(w.html().indexOf('data-testid="seguridad"'));
        const estados = w.findAll('ol[aria-label="Progreso"] li').map((li) => li.attributes('data-estado'));
        expect(estados).toEqual(['completado', 'actual', 'pendiente']);
        expect(w.text()).toContain('Mercado Pago');
        expect(w.find('[data-testid="seguridad"]').text()).toContain('Pago seguro');
        expect(w.find('main #hijo').exists()).toBe(true);
    });

    it('el avance y el reloj comparten una franja fija bajo el Navbar', async () => {
        useReserva().iniciar(7, [{ id: 1 }]);
        const w = await montar(CheckoutLayout, { paso: 'pago', temporizador: true });
        const franja = w.find('[data-testid="franja-checkout"]');
        expect(franja.classes()).toContain('sticky');
        expect(franja.find('ol[aria-label="Progreso"]').exists()).toBe(true);
        expect(franja.find('[role="timer"]').exists()).toBe(true);
        expect(w.html().indexOf('<navbar-stub')).toBeLessThan(w.html().indexOf('data-testid="franja-checkout"'));
        expect(w.find('main [data-testid="seguridad"]').exists()).toBe(true);
    });

    it('el temporizador de reserva solo aparece si la ruta lo pide y hay una reserva vigente', async () => {
        useReserva().iniciar(7, [{ id: 1 }, { id: 2 }]);
        expect((await montar(CheckoutLayout, { paso: 'pago' })).find('[role="timer"]').exists()).toBe(false);
        expect((await montar(CheckoutLayout, { paso: 'pago', temporizador: true })).find('[role="timer"]').exists()).toBe(true);

        useReserva().limpiar();
        expect((await montar(CheckoutLayout, { paso: 'pago', temporizador: true })).find('[role="timer"]').exists()).toBe(false);
    });

    it('no promete lo que no existe (sin PCI-DSS, 3D Secure ni garantías inventadas)', async () => {
        const texto = (await montar(CheckoutLayout, { paso: 'asientos' })).text();
        expect(texto).not.toMatch(/PCI|3D Secure|PROFECO|SPEI/i);
    });
});

describe('OnboardingB2BLayout', () => {
    it('con meta.pasoSolicitud muestra los 3 pasos del alta; sin ella, no', async () => {
        const w = await montar(OnboardingB2BLayout, { pasoSolicitud: 'recintos' }, 'cliente');
        expect(w.find('[data-layout="onboarding"]').exists()).toBe(true);
        expect(w.findAll('ol[aria-label="Progreso"] li .truncate').map((e) => e.text())).toEqual(['Datos fiscales', 'Recintos y planos', 'Cotización y contrato']);
        expect(w.findAll('ol li')[1].attributes('data-estado')).toBe('actual');

        expect((await montar(OnboardingB2BLayout, {}, 'cliente')).find('ol[aria-label="Progreso"]').exists()).toBe(false);
    });

    it('monta el mismo Navbar del sitio público y la vista dentro de main', async () => {
        const w = await montar(OnboardingB2BLayout, {}, 'cliente');
        expect(w.find('navbar-stub').exists()).toBe(true);
        expect(w.find('main #hijo').exists()).toBe(true);
    });

    it('el Navbar real conserva la marca, el interruptor de tema y el menú de cuenta', async () => {
        const w = await montar(OnboardingB2BLayout, {}, 'cliente', { Navbar: false });
        expect(w.find('header [data-testid="brand-logo"]').exists()).toBe(true);
        expect(w.find('header [data-testid="tema"]').exists()).toBe(true);
        expect(w.find('button[aria-label="Menú de perfil"]').exists()).toBe(true);
    });

    it('sin sesión el Navbar del alta ofrece iniciar sesión y crear cuenta', async () => {
        const w = await montar(OnboardingB2BLayout, {}, null, { Navbar: false });
        expect(w.find('a[href="/login"]').exists()).toBe(true);
        expect(w.find('a[href="/registro"]').exists()).toBe(true);
    });

    it('el avance de 3 pasos queda debajo del Navbar', async () => {
        const w = await montar(OnboardingB2BLayout, { pasoSolicitud: 'datos' });
        const html = w.html();
        expect(html.indexOf('<navbar-stub')).toBeGreaterThan(-1);
        expect(html.indexOf('<navbar-stub')).toBeLessThan(html.indexOf('data-testid="avance-solicitud"'));
    });
});

describe('BackofficeLayout', () => {
    it('usa el Navbar corporativo y no tiene barra lateral, barra superior ni sub-barra de pestañas', async () => {
        for (const area of ['admin', 'organizador']) {
            const w = await montar(BackofficeLayout, { area }, 'admin');
            expect(w.find('navbar-stub').exists()).toBe(true);
            expect(w.find('[data-layout="backoffice"]').attributes('data-area')).toBe(area);
            expect(w.find('aside').exists()).toBe(false);
            expect(w.find('[data-testid="subnavegacion"]').exists()).toBe(false);
            expect(w.find('nav[aria-label="Navegación principal"]').exists()).toBe(false);
        }
    });

    it('el Navbar queda arriba y la vista dentro de un único main', async () => {
        const w = await montar(BackofficeLayout, { area: 'admin' }, 'admin');
        expect(w.html().indexOf('<navbar-stub')).toBeLessThan(w.html().indexOf('<main'));
        expect(w.findAll('main')).toHaveLength(1);
        expect(w.find('main #hijo').exists()).toBe(true);
    });

    it('las migas solo aparecen en pantallas de detalle (las principales ya tienen título y pestaña activa)', async () => {
        const principal = await montar(BackofficeLayout, { area: 'admin', migas: [{ label: 'Administración' }, { label: 'Usuarios' }] }, 'admin');
        expect(principal.find('nav[aria-label="Migas de pan"]').exists()).toBe(false);

        const detalle = await montar(BackofficeLayout, { area: 'admin', migas: [{ label: 'Solicitudes', to: '/admin/solicitudes' }, { label: 'Expediente' }] }, 'admin');
        expect(detalle.find('nav[aria-label="Migas de pan"]').text()).toContain('Expediente');
    });
});

describe('OperacionSitioLayout', () => {
    it('usa el Navbar corporativo y muestra el título de la herramienta y el estado de conexión', async () => {
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true);
        const w = await montar(OperacionSitioLayout, { titulo: 'Punto de venta' }, 'vendedor');
        expect(w.find('[data-layout="sitio"]').exists()).toBe(true);
        expect(w.find('navbar-stub').exists()).toBe(true);
        expect(w.find('h1').text()).toBe('Punto de venta');
        expect(w.find('[data-testid="conexion"]').text()).toContain('En línea');
        expect(w.find('main #hijo').exists()).toBe(true);
    });

    it('avisa cuando se pierde la conexión', async () => {
        const w = await montar(OperacionSitioLayout, { titulo: 'Control de acceso' }, 'acceso');
        window.dispatchEvent(new Event('offline'));
        await flushPromises();
        expect(w.find('[data-testid="conexion"]').text()).toContain('Sin conexión');
        window.dispatchEvent(new Event('online'));
    });

    it('cada rol ve solo las herramientas de sitio que puede usar', async () => {
        const enlaces = async (rol) => (await montar(OperacionSitioLayout, { titulo: 'x' }, rol)).findAll('nav[aria-label="Herramientas de sitio"] a').map((a) => a.text());

        // Con una sola herramienta no hay navegación; el cajero tiene además «Mis ventas de hoy» (RF-30).
        expect(await enlaces('vendedor')).toEqual(['Punto de venta', 'Mis ventas de hoy']);
        expect(await enlaces('acceso')).toEqual([]);
        expect(await enlaces('organizador')).toEqual(['Punto de venta', 'Control de acceso']);
        expect(await enlaces('admin')).toEqual(['Punto de venta', 'Control de acceso']);
    });
});
