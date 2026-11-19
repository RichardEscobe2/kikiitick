import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }), useRoute: () => ({ query: {} }) }));

import Home from '../Home.vue';

const EVENTOS = [
    { id: 1, titulo: 'Torneo Estelar', categoria: 'Deportes', teatro_nombre: 'Arena Neza', fecha_hora: '2030-12-12T20:00:00', precio_desde: 300, imagen_url: 'x.jpg', descripcion: '' },
    { id: 2, titulo: 'Noche de Stand Up', categoria: 'StandUp', teatro_nombre: 'Foro Sur', fecha_hora: '2030-11-14T21:00:00', precio_desde: 300, imagen_url: 'y.jpg', descripcion: '' },
    { id: 3, titulo: 'El Fantasma', categoria: 'Teatro', teatro_nombre: 'Metropólitan', fecha_hora: '2030-12-05T19:30:00', precio_desde: 480, imagen_url: 'z.jpg', descripcion: '' },
];
const CATALOGO = { categorias: [
    { valor: 'Concierto', etiqueta: 'Concierto' }, { valor: 'Teatro', etiqueta: 'Teatro' }, { valor: 'Deportes', etiqueta: 'Deportes' }, { valor: 'StandUp', etiqueta: 'Stand Up' },
] };

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' }, EventCard: { props: ['evento'], template: '<article data-testid="evento">{{ evento.titulo }}</article>' } };

async function montar() {
    const w = mount(Home, { global: { stubs } });
    await flushPromises();

    return w;
}

describe('Home', () => {
    beforeEach(() => {
        api.get.mockReset();
        api.get.mockImplementation(async (url) => (url === '/api/catalogos' ? CATALOGO : EVENTOS));
    });

    it('las categorías salen del catálogo oficial y solo se ofrecen las que tienen eventos', async () => {
        const w = await montar();
        const chips = w.findAll('button[aria-pressed]').map((b) => b.text()).filter((t) => ['Concierto', 'Teatro', 'Deportes', 'Stand Up'].includes(t));
        expect(chips).toEqual(['Teatro', 'Deportes', 'Stand Up']);   // «Concierto» no tiene eventos; «StandUp» se muestra como «Stand Up»
        expect(api.get).toHaveBeenCalledWith('/api/catalogos', { silencioso: true });
    });

    it('elegir una categoría filtra el listado y se anuncia como botón presionado', async () => {
        const w = await montar();
        expect(w.findAll('[data-testid="evento"]').length).toBeGreaterThan(0);
        const chip = w.findAll('button').find((b) => b.text() === 'Stand Up');
        await chip.trigger('click');
        expect(chip.attributes('aria-pressed')).toBe('true');
        const titulos = w.findAll('[data-testid="evento"]').map((e) => e.text());
        expect(titulos).toEqual(['Noche de Stand Up']);
    });

    it('si el catálogo falla se usan las categorías de los propios eventos', async () => {
        api.get.mockImplementation(async (url) => { if (url === '/api/catalogos') throw new Error('x'); return EVENTOS; });
        const w = await montar();
        expect(w.findAll('button').some((b) => b.text() === 'StandUp')).toBe(true);
    });

    it('si falla la carga de eventos lo dice como alerta', async () => {
        api.get.mockImplementation(async (url) => { if (url === '/api/eventos') throw new Error('x'); return CATALOGO; });
        const w = await montar();
        expect(w.find('[role="alert"]').text()).toMatch(/no se pudieron cargar los eventos/i);
    });

    it('no contiene texto inventado: sin soporte 24/7, cifras de usuarios ni suscripción falsa', async () => {
        const texto = (await montar()).text();
        expect(texto).not.toMatch(/24\/7|10,000|suscribirme|wallet|nfc/i);
    });

    it('invita a organizadores a solicitar acceso (flujo real)', async () => {
        const w = await montar();
        expect(w.text()).toContain('Solicitar acceso como organizador');
    });

    it('sin resultados ofrece limpiar los filtros', async () => {
        const w = await montar();
        await w.find('input[type="text"]').setValue('zzzz');
        expect(w.text()).toMatch(/no se encontraron eventos/i);
        await w.findAll('button').find((b) => b.text() === 'Limpiar filtros').trigger('click');
        expect(w.findAll('[data-testid="evento"]').length).toBeGreaterThan(0);
    });
});
