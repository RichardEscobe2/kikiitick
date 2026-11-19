import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }), useRoute: () => ({ query: {} }) }));

import Home from '../Home.vue';

const ev = (id, extra = {}) => ({
    id, titulo: `Evento ${id}`, subtitulo: null, descripcion: '', categoria: 'Deportes', imagen_url: `${id}.jpg`, teatro_nombre: 'Arena Neza', teatro_ciudad: 'Nezahualcóyotl',
    fecha_hora: `2030-12-${String(10 + id).padStart(2, '0')}T20:00:00`, precio_desde: 300, butacas_totales: 100, butacas_disponibles: 100, ...extra,
});
const EVENTOS = [
    ev(1, { titulo: 'Torneo Estelar', butacas_disponibles: 20 }),
    ev(2, { titulo: 'Noche de Stand Up', categoria: 'StandUp', teatro_nombre: 'Foro Sur', teatro_ciudad: 'Texcoco' }),
    ev(3, { titulo: 'El Fantasma', categoria: 'Teatro', teatro_nombre: 'Metropólitan', teatro_ciudad: 'Ciudad de México', butacas_disponibles: 60 }),
    ev(4, { titulo: 'Concierto Sinfónico', categoria: 'Concierto', teatro_nombre: 'Metropólitan', teatro_ciudad: 'Ciudad de México' }),
    ev(5, { titulo: 'Festival Cervecero', categoria: 'Festival' }),
    ev(6, { titulo: 'Gala de Ballet', categoria: 'Teatro', teatro_nombre: 'Metropólitan', teatro_ciudad: 'Ciudad de México' }),
];
const CATALOGO = { categorias: [
    { valor: 'Concierto', etiqueta: 'Concierto' }, { valor: 'Teatro', etiqueta: 'Teatro' }, { valor: 'Deportes', etiqueta: 'Deportes' }, { valor: 'StandUp', etiqueta: 'Stand Up' },
] };

const stubs = {
    RouterLink: { props: ['to'], template: '<a :href="typeof to === \'string\' ? to : \'#\'"><slot /></a>' },
    EventCard: { props: ['evento'], template: '<article data-testid="evento">{{ evento.titulo }}</article>' },
};

async function montar() {
    const w = mount(Home, { global: { stubs } });
    await flushPromises();

    return w;
}
const tarjetas = (w) => w.findAll('[data-testid="evento"]').map((e) => e.text());

describe('Home', () => {
    beforeEach(() => {
        api.get.mockReset();
        api.get.mockImplementation(async (url) => (url === '/api/catalogos' ? CATALOGO : EVENTOS));
    });

    it('el hero muestra el evento destacado (el más ocupado) con sus dos acciones y no lo repite en las tarjetas', async () => {
        const w = await montar();
        const hero = w.find('[data-testid="evento-destacado"]');
        expect(hero.text()).toContain('Torneo Estelar');
        expect(hero.text()).toContain('Comprar boletos');
        expect(hero.text()).toContain('Ver detalles');
        expect(tarjetas(w)).not.toContain('Torneo Estelar');
    });

    it('«Eventos destacados» muestra 3 tarjetas y «Próximos eventos» el resto por fecha', async () => {
        const w = await montar();
        expect(tarjetas(w)).toHaveLength(3);
        const proximos = w.findAll('[data-testid="proximo-evento"]').map((e) => e.text());
        expect(proximos).toHaveLength(2);
        expect(proximos.join(' ')).toMatch(/Evento|Gala|Festival|Concierto|Stand/);
        expect(w.find('#titulo-proximos').text()).toBe('Próximos eventos');
    });

    it('«Ver toda la cartelera» muestra todos los demás eventos arriba y oculta «Próximos»', async () => {
        const w = await montar();
        await w.findAll('button').find((b) => b.text().includes('Ver toda la cartelera')).trigger('click');
        expect(tarjetas(w)).toHaveLength(5);
        expect(w.find('#titulo-proximos').exists()).toBe(false);
    });

    it('las categorías salen del catálogo con ícono y solo se ofrecen las que tienen eventos', async () => {
        const w = await montar();
        const chips = w.findAll('[role="group"][aria-label="Categorías"] button').map((b) => b.text());
        expect(chips).toEqual(['Todos los eventos', 'Concierto', 'Teatro', 'Deportes', 'Stand Up', 'Festival']);   // «Festival» no está en el catálogo de la prueba: se añade al final
    });

    it('elegir una categoría filtra el listado y se anuncia como botón presionado', async () => {
        const w = await montar();
        const chip = w.findAll('[role="group"][aria-label="Categorías"] button').find((b) => b.text() === 'Stand Up');
        await chip.trigger('click');
        expect(chip.attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-testid="evento-destacado"]').text()).toContain('Noche de Stand Up');
        expect(tarjetas(w)).toEqual([]);
    });

    it('si el catálogo falla se usan las categorías de los propios eventos', async () => {
        api.get.mockImplementation(async (url) => { if (url === '/api/catalogos') throw new Error('x'); return EVENTOS; });
        const w = await montar();
        expect(w.findAll('[role="group"][aria-label="Categorías"] button').some((b) => b.text() === 'StandUp')).toBe(true);
    });

    it('el buscador ofrece ciudades con eventos y filtra por la elegida', async () => {
        const w = await montar();
        const opciones = w.findAll('select')[1].findAll('option').map((o) => o.text());
        expect(opciones).toEqual(['Todas las ciudades', 'Ciudad de México', 'Nezahualcóyotl', 'Texcoco']);
        await w.findAll('select')[1].setValue('Texcoco');
        expect(w.find('[data-testid="evento-destacado"]').text()).toContain('Noche de Stand Up');
    });

    it('si falla la carga de eventos lo dice como alerta', async () => {
        api.get.mockImplementation(async (url) => { if (url === '/api/eventos') throw new Error('x'); return CATALOGO; });
        const w = await montar();
        expect(w.find('[role="alert"]').text()).toMatch(/no se pudieron cargar los eventos/i);
    });

    it('no contiene texto inventado: sin soporte 24/7, cifras de usuarios, wallet, NFC ni planes', async () => {
        const texto = (await montar()).text();
        expect(texto).not.toMatch(/24\/7|10,000|suscribirme|wallet|nfc|CFDI|SPEI|PCI|plan(es)? y precios/i);
    });

    it('el banner de organizadores lleva a la solicitud de alta', async () => {
        const w = await montar();
        expect(w.text()).toContain('¿Organizas eventos? Renta KikiiTick para tu recinto');
        const enlace = w.findAll('a').find((a) => a.text().includes('Solicitar acceso como organizador'));
        expect(enlace.attributes('href')).toBe('/solicitud/nueva');
    });

    it('sin resultados ofrece limpiar los filtros', async () => {
        const w = await montar();
        await w.find('input[type="text"]').setValue('zzzz');
        expect(w.text()).toMatch(/no se encontraron eventos/i);
        await w.findAll('button').find((b) => b.text() === 'Limpiar filtros').trigger('click');
        expect(w.find('[data-testid="evento-destacado"]').exists()).toBe(true);
    });
});
