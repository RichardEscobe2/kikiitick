import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { h } from 'vue';
import { RouterView, createMemoryHistory, createRouter } from 'vue-router';

vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn().mockResolvedValue({}) } }));
vi.mock('../../../router', () => ({ default: { push: vi.fn(), currentRoute: { value: { fullPath: '/' } } } }));

import axios from 'axios';
import { useAuth } from '../../../composables/useAuth';
import MenuCuenta from '../../layout/MenuCuenta.vue';
import Navbar from '../../Navbar.vue';
import Dropdown from '../Dropdown.vue';
import ThemeToggle from '../ThemeToggle.vue';

const Vacia = { render: () => h('div') };
async function montar(componente, { rol = 'cliente', props = {}, slots = {} } = {}) {
    useAuth().user.value = rol ? { id: 1, nombre: 'Rodrigo Valdés', rol, taquilla: rol === 'vendedor' ? { nombre: 'Caja 2' } : null } : null;
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:pathMatch(.*)*', component: Vacia }] });
    router.push('/');
    await router.isReady();
    const w = mount(componente, { props, slots, global: { plugins: [router], stubs: { RouterLink: false } }, attachTo: document.body });
    await flushPromises();

    return w;
}

describe('ThemeToggle', () => {
    beforeEach(() => { document.documentElement.classList.remove('dark'); localStorage.clear(); });

    it('alterna el modo oscuro y actualiza aria-pressed y la etiqueta', async () => {
        const w = await montar(ThemeToggle, { rol: null });
        const b = w.find('[data-testid="tema"]');
        expect(b.attributes('aria-pressed')).toBe('false');
        expect(b.attributes('aria-label')).toBe('Cambiar a modo oscuro');
        await b.trigger('click');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(b.attributes('aria-pressed')).toBe('true');
        expect(b.attributes('aria-label')).toBe('Cambiar a modo claro');
        document.documentElement.classList.remove('dark');
    });
});

describe('Dropdown', () => {
    const opciones = '<a role="menuitem" href="#a">A</a><a role="menuitem" href="#b">B</a><a role="menuitem" href="#c">C</a>';

    it('abre y cierra con el disparador y anuncia su estado', async () => {
        const w = await montar(Dropdown, { rol: null, props: { etiqueta: 'Cuenta' }, slots: { default: opciones, disparador: 'Abrir' } });
        const boton = w.find('button');
        expect(boton.attributes('aria-haspopup')).toBe('menu');
        expect(boton.attributes('aria-expanded')).toBe('false');
        await boton.trigger('click');
        expect(w.find('[role="menu"]').exists()).toBe(true);
        expect(boton.attributes('aria-expanded')).toBe('true');
        await boton.trigger('click');
        expect(w.find('[role="menu"]').exists()).toBe(false);
    });

    it('con flecha abajo abre y enfoca la primera opción; las flechas recorren y Esc cierra devolviendo el foco', async () => {
        const w = await montar(Dropdown, { rol: null, props: { etiqueta: 'Cuenta' }, slots: { default: opciones, disparador: 'Abrir' } });
        await w.find('button').trigger('keydown', { key: 'ArrowDown' });
        await flushPromises();
        const items = w.findAll('[role="menuitem"]');
        expect(document.activeElement).toBe(items[0].element);
        await w.find('[role="menu"]').trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(items[1].element);
        await w.find('[role="menu"]').trigger('keydown', { key: 'End' });
        expect(document.activeElement).toBe(items[2].element);
        await w.find('[role="menu"]').trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(items[0].element);
        await w.find('[role="menu"]').trigger('keydown', { key: 'Escape' });
        await flushPromises();
        expect(w.find('[role="menu"]').exists()).toBe(false);
        expect(document.activeElement).toBe(w.find('button').element);
    });

    it('elegir una opción o pulsar fuera lo cierra', async () => {
        const w = await montar(Dropdown, { rol: null, props: { etiqueta: 'Cuenta' }, slots: { default: opciones, disparador: 'Abrir' } });
        await w.find('button').trigger('click');
        await w.find('[role="menuitem"]').trigger('click');
        expect(w.find('[role="menu"]').exists()).toBe(false);

        await w.find('button').trigger('click');
        document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        await flushPromises();
        expect(w.find('[role="menu"]').exists()).toBe(false);
    });
});

describe('MenuCuenta', () => {
    beforeEach(() => axios.post.mockClear());
    const abrir = async (rol) => {
        const w = await montar(MenuCuenta, { rol });
        await w.find('button[aria-label="Menú de perfil"]').trigger('click');
        return w;
    };
    const opcionesDe = (w) => w.findAll('[role="menuitem"]').map((o) => o.text());

    it('cliente: opciones de su rol y cerrar sesión al final', async () => {
        const w = await abrir('cliente');
        expect(opcionesDe(w)).toEqual(['Mis boletos', 'Mi perfil', 'Solicitar ser organizador', 'Mis solicitudes', 'Cerrar sesión']);
        expect(w.find('[data-testid="cuenta-cabecera"]').text()).toContain('Rodrigo Valdés');
        expect(w.find('[data-testid="cuenta-cabecera"]').text()).toContain('Cliente');
    });

    it('admin: administración, operación y supervisión, cuenta y cerrar sesión al final', async () => {
        expect(opcionesDe(await abrir('admin'))).toEqual(['Solicitudes', 'Usuarios', 'Bitácora de auditoría', 'Dashboard', 'Mis recintos', 'Eventos', 'Taquillas y personal', 'Taquilla POS', 'Control de acceso', 'Explorar cartelera', 'Mis boletos', 'Mi perfil', 'Cerrar sesión']);
    });

    it('organizador: dashboard, recintos, eventos, taquillas y personal', async () => {
        const o = opcionesDe(await abrir('organizador'));
        expect(o.slice(0, 4)).toEqual(['Dashboard', 'Mis recintos', 'Eventos', 'Taquillas y personal']);
        expect(o.at(-1)).toBe('Cerrar sesión');
    });

    it('vendedor: taquilla POS y su caja; personal de acceso: control de acceso', async () => {
        const v = await abrir('vendedor');
        expect(opcionesDe(v)).toEqual(['Taquilla POS', 'Cerrar sesión']);
        expect(v.find('[data-testid="cuenta-cabecera"]').text()).toContain('Caja: Caja 2');
        expect(opcionesDe(await abrir('acceso'))).toEqual(['Control de acceso', 'Cerrar sesión']);
    });

    it('cerrar sesión llama al backend', async () => {
        const w = await abrir('cliente');
        await w.find('[data-testid="salir"]').trigger('click');
        expect(axios.post).toHaveBeenCalledWith('/api/logout');
    });
});

describe('Navbar corporativo', () => {
    it('invitado: marca, interruptor de tema y par iniciar sesión / crear cuenta; sin buscador ni fila de enlaces', async () => {
        const w = await montar(Navbar, { rol: null });
        expect(w.find('[data-testid="brand-logo"]').exists()).toBe(true);
        expect(w.find('[data-testid="tema"]').exists()).toBe(true);
        expect(w.find('a[href="/login"]').exists()).toBe(true);
        expect(w.find('a[href="/registro"]').exists()).toBe(true);
        expect(w.find('[role="search"]').exists()).toBe(false);
        expect(w.find('input').exists()).toBe(false);
        expect(w.find('nav').exists()).toBe(false);
        expect(w.find('button[aria-label="Menú de perfil"]').exists()).toBe(false);
    });

    it('con sesión: interruptor de tema y menú de cuenta, sin botones de invitado', async () => {
        const w = await montar(Navbar, { rol: 'admin' });
        expect(w.find('[data-testid="tema"]').exists()).toBe(true);
        expect(w.find('button[aria-label="Menú de perfil"]').exists()).toBe(true);
        expect(w.find('a[href="/registro"]').exists()).toBe(false);
        expect(w.text()).toContain('Administrador');
    });
});
