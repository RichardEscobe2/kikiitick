import { mount } from '@vue/test-utils';
import { ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';

const autenticado = ref(false);
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ isAuthenticated: autenticado }) }));

import BottomTabBar from '../BottomTabBar.vue';
import { pestanaActiva, pestanasPara } from '../../config/navMovil';

const montar = () => mount(BottomTabBar, { global: { stubs: { RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' } }, mocks: { $route: { name: 'Home' } } } });

describe('BottomTabBar (F1-02)', () => {
    it('la primera pestaña es «Explorar» (no «Discover») con icono de brújula, no de lupa', () => {
        const w = montar();
        const primera = w.findAll('a')[0];
        expect(primera.text()).toBe('Explorar');
        expect(w.text()).not.toContain('Discover');
        expect(primera.find('svg').classes().join(' ')).toContain('lucide-compass');
        expect(primera.attributes('href')).toBe('/');
    });

    it('no contiene ningún buscador', () => {
        expect(montar().find('[role="search"], input').exists()).toBe(false);
    });
});

describe('Barra inferior del cliente', () => {
    const cliente = pestanasPara(true, 'cliente');

    it('ofrece exactamente Explorar, Boletos y Perfil', () => {
        expect(cliente.map((p) => p.label)).toEqual(['Explorar', 'Boletos', 'Perfil']);
    });

    it('las solicitudes y el alta como organizador mantienen activa la pestaña Perfil', () => {
        for (const ruta of ['/perfil', '/mis-solicitudes', '/mis-solicitudes/7', '/solicitud/nueva', '/solicitud/nueva/recintos']) {
            expect(pestanaActiva(cliente, ruta), ruta).toBe('/perfil');
        }
    });
});
