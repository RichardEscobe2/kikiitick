import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { Inbox, Users } from 'lucide-vue-next';
import AppBreadcrumb from '../AppBreadcrumb.vue';
import SubNavegacion from '../SubNavegacion.vue';

const Vacia = { template: '<div />' };
const nuevoRouter = () => createRouter({
    history: createMemoryHistory(),
    routes: ['/', '/admin/solicitudes', '/admin/solicitudes/7', '/admin/usuarios'].map((path) => ({ path, component: Vacia })),
});

async function montar(componente, props = {}, ruta = '/admin/solicitudes', opciones = {}) {
    const router = nuevoRouter();
    router.push(ruta);
    await router.isReady();
    return mount(componente, { props, global: { plugins: [router], stubs: { RouterLink: false } }, attachTo: document.body, ...opciones });
}

describe('AppBreadcrumb', () => {
    it('lista las migas; las intermedias son enlaces y la última marca la página actual', async () => {
        const w = await montar(AppBreadcrumb, { items: [{ label: 'Solicitudes', to: '/admin/solicitudes' }, { label: 'SOL-0007' }] });
        expect(w.find('nav').attributes('aria-label')).toBe('Migas de pan');
        expect(w.findAll('li')).toHaveLength(2);
        expect(w.findAll('a')).toHaveLength(1);
        expect(w.findAll('li')[1].attributes('aria-current')).toBe('page');
    });

    it('sin items no dibuja nada', async () => {
        const w = await montar(AppBreadcrumb, { items: [] });
        expect(w.find('nav').exists()).toBe(false);
    });
});

describe('SubNavegacion', () => {
    const secciones = [
        { label: 'Solicitudes', to: '/admin/solicitudes', icon: Inbox },
        { label: 'Usuarios', to: '/admin/usuarios', icon: Users },
    ];

    it('nombra el módulo y lista sus secciones como enlaces navegables', async () => {
        const w = await montar(SubNavegacion, { titulo: 'Administración', secciones });
        expect(w.text()).toContain('Administración');
        expect(w.find('nav').attributes('aria-label')).toBe('Secciones de Administración');
        expect(w.findAll('nav a').map((a) => [a.text(), a.attributes('href')])).toEqual([['Solicitudes', '/admin/solicitudes'], ['Usuarios', '/admin/usuarios']]);
    });

    it('marca la sección actual con aria-current, también en rutas hijas', async () => {
        const w = await montar(SubNavegacion, { titulo: 'Administración', secciones }, '/admin/solicitudes/7');
        const actual = w.findAll('nav a').filter((a) => a.attributes('aria-current'));
        expect(actual).toHaveLength(1);
        expect(actual[0].text()).toBe('Solicitudes');
        expect(actual[0].attributes('aria-current')).toBe('true');
    });

    it('con una sola sección no dibuja pestañas (el título ya dice dónde está el usuario)', async () => {
        const w = await montar(SubNavegacion, { titulo: 'Punto de venta', secciones: [secciones[0]], comoH1: true });
        expect(w.find('nav').exists()).toBe(false);
        expect(w.find('h1').text()).toBe('Punto de venta');
    });

    it('renderiza el slot a la derecha (p. ej. estado de conexión)', async () => {
        const w = await montar(SubNavegacion, { titulo: 'X', secciones }, '/admin/solicitudes', { slots: { default: '<span id="lateral">En línea</span>' } });
        expect(w.find('#lateral').exists()).toBe(true);
    });
});
