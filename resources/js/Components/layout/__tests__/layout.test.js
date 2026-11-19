import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { Inbox, Users } from 'lucide-vue-next';
import AppBreadcrumb from '../AppBreadcrumb.vue';
import AppSidebar from '../AppSidebar.vue';
import AppTopbar from '../AppTopbar.vue';

const Vacia = { template: '<div />' };
const nuevoRouter = () => createRouter({
    history: createMemoryHistory(),
    routes: ['/', '/admin/solicitudes', '/admin/solicitudes/7', '/admin/usuarios'].map((path) => ({ path, component: Vacia })),
});

const grupos = [{ titulo: 'Administración', items: [
    { label: 'Solicitudes', to: '/admin/solicitudes', icon: Inbox },
    { label: 'Usuarios', to: '/admin/usuarios', icon: Users },
] }];

async function montar(componente, props = {}, ruta = '/admin/solicitudes', opciones = {}) {
    const router = nuevoRouter();
    router.push(ruta);
    await router.isReady();
    return mount(componente, { props, global: { plugins: [router], stubs: { RouterLink: false } }, attachTo: document.body, ...opciones });
}

describe('AppSidebar', () => {
    it('es una navegación con nombre, grupos titulados y enlaces', async () => {
        const w = await montar(AppSidebar, { grupos });
        expect(w.find('nav').attributes('aria-label')).toBe('Navegación principal');
        expect(w.find('h2').text()).toBe('Administración');
        expect(w.findAll('nav a').map((a) => a.text())).toEqual(['Solicitudes', 'Usuarios']);
    });

    it('marca la sección actual con aria-current, también en rutas hijas', async () => {
        const w = await montar(AppSidebar, { grupos }, '/admin/solicitudes/7');
        const actual = w.findAll('nav a').filter((a) => a.attributes('aria-current'));
        expect(actual).toHaveLength(1);
        expect(actual[0].text()).toBe('Solicitudes');
    });

    it('en modo cajón (móvil) se cierra con el botón, con Esc y al elegir un enlace', async () => {
        const w = await montar(AppSidebar, { grupos, movil: true, abierto: true });
        await w.find('[data-testid="cerrar-menu"]').trigger('click');
        await w.find('aside').trigger('keydown', { key: 'Escape' });
        await w.findAll('nav a')[1].trigger('click');
        expect(w.emitted('cerrar')).toHaveLength(3);
    });

    it('al abrirse en móvil recibe el foco; Esc cierra desde cualquier parte y el foco vuelve a quien lo abrió', async () => {
        const abridor = document.createElement('button');
        document.body.appendChild(abridor);
        abridor.focus();

        const w = await montar(AppSidebar, { grupos, movil: true, abierto: false });
        await w.setProps({ abierto: true });
        await nextTick();
        expect(w.find('aside').element.contains(document.activeElement)).toBe(true);

        // Esc llega al documento aunque el foco esté fuera del cajón (p. ej. tras tocar el fondo).
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(w.emitted('cerrar')).toHaveLength(1);

        await w.setProps({ abierto: false });
        await nextTick();
        expect(document.activeElement).toBe(abridor);
    });

    it('el escritorio (no móvil) ignora Esc', async () => {
        const w = await montar(AppSidebar, { grupos });
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(w.emitted('cerrar')).toBeUndefined();
    });

    it('en móvil cerrado no ocupa espacio ni recibe foco', async () => {
        const w = await montar(AppSidebar, { grupos, movil: true, abierto: false });
        expect(w.find('aside').attributes('inert')).toBeDefined();
        expect(w.find('aside').classes()).toContain('-translate-x-full');
    });
});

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

describe('AppTopbar', () => {
    beforeEach(() => { document.documentElement.classList.remove('dark'); localStorage.clear(); });

    const usuario = { nombre: 'Rodrigo Valdés', rol: 'admin' };

    it('muestra al usuario con su rol en español y emite salir', async () => {
        const w = await montar(AppTopbar, { usuario });
        expect(w.text()).toContain('Rodrigo Valdés');
        expect(w.text()).toContain('Administrador');
        await w.find('[data-testid="salir"]').trigger('click');
        expect(w.emitted('salir')).toHaveLength(1);
    });

    it('el botón del menú móvil emite menu y tiene nombre accesible', async () => {
        const w = await montar(AppTopbar, { usuario });
        const boton = w.find('[data-testid="abrir-menu"]');
        expect(boton.attributes('aria-label')).toBe('Abrir menú de navegación');
        await boton.trigger('click');
        expect(w.emitted('menu')).toHaveLength(1);
    });

    it('el interruptor de tema alterna el modo oscuro y actualiza su etiqueta y aria-pressed', async () => {
        const w = await montar(AppTopbar, { usuario });
        const boton = w.find('[data-testid="tema"]');
        expect(boton.attributes('aria-pressed')).toBe('false');
        await boton.trigger('click');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(boton.attributes('aria-pressed')).toBe('true');
        expect(boton.attributes('aria-label')).toBe('Cambiar a modo claro');
    });

    it('en una pantalla heredada el interruptor se deshabilita y lo explica', async () => {
        const { useTheme } = await import('../../../composables/useTheme');
        const tema = useTheme();
        tema.forzarClaro(true);
        const w = await montar(AppTopbar, { usuario });
        const boton = w.find('[data-testid="tema"]');
        expect(boton.attributes('disabled')).toBeDefined();
        expect(boton.attributes('title')).toMatch(/pantalla/i);
        tema.forzarClaro(false);
    });

    it('renderiza las migas recibidas por slot', async () => {
        const w = await montar(AppTopbar, { usuario }, '/admin/solicitudes', { slots: { default: '<span id="migas">Migas</span>' } });
        expect(w.find('#migas').exists()).toBe(true);
    });
});
