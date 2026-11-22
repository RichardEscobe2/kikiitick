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
        routes: [{ path: '/', component: Layout, children: [{ path: 'prueba', component: Hijo, meta }] }],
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

    it('el temporizador de reserva solo aparece si la ruta lo pide y hay una reserva vigente', async () => {
        useReserva().iniciar(7, [1, 2]);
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
    const pestanas = (w) => w.find('[data-testid="subnavegacion"] nav').findAll('a').map((a) => a.text());

    it('usa el Navbar corporativo y no tiene barra lateral ni barra superior propia', async () => {
        const w = await montar(BackofficeLayout, { area: 'admin' }, 'admin');
        expect(w.find('navbar-stub').exists()).toBe(true);
        expect(w.find('aside').exists()).toBe(false);
        expect(w.find('[data-testid="abrir-menu"]').exists()).toBe(false);
        expect(w.find('nav[aria-label="Navegación principal"]').exists()).toBe(false);
    });

    it('área admin con rol admin: sub-barra de administración y sin entradas de organizador', async () => {
        const w = await montar(BackofficeLayout, { area: 'admin' }, 'admin');
        expect(w.find('[data-layout="backoffice"]').attributes('data-area')).toBe('admin');
        expect(w.find('[data-testid="subnavegacion"]').text()).toContain('Administración');
        expect(pestanas(w)).toEqual(['Solicitudes', 'Usuarios', 'Bitácora de auditoría']);
    });

    it('área organizador: pestañas del organizador, también para un admin que entra a soportarlo', async () => {
        for (const rol of ['organizador', 'admin']) {
            const w = await montar(BackofficeLayout, { area: 'organizador' }, rol);
            expect(pestanas(w)).toContain('Mis recintos');
            expect(pestanas(w)).toContain('Personal de puerta');
            expect(pestanas(w).join()).not.toMatch(/Finanzas|Configuración|Usuarios/);
        }
    });

    it('la sub-barra queda justo debajo del Navbar y la vista dentro de main', async () => {
        const w = await montar(BackofficeLayout, { area: 'admin' }, 'admin');
        const html = w.html();
        expect(html.indexOf('<navbar-stub')).toBeLessThan(html.indexOf('data-testid="subnavegacion"'));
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

        // Con una sola herramienta no hay navegación (el título ya dice dónde está el operador).
        expect(await enlaces('vendedor')).toEqual([]);
        expect(await enlaces('acceso')).toEqual([]);
        expect(await enlaces('organizador')).toEqual(['Punto de venta', 'Control de acceso']);
        expect(await enlaces('admin')).toEqual(['Punto de venta', 'Control de acceso']);
    });
});
