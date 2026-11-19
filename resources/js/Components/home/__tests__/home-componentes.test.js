import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }), useRoute: () => ({ query: {} }) }));

import EventCard from '../../EventCard.vue';
import BrandLogo from '../../ui/BrandLogo.vue';
import CategoriaPills from '../CategoriaPills.vue';
import HomeHero from '../HomeHero.vue';
import ProximoItem from '../ProximoItem.vue';

const RouterLink = { props: ['to'], template: '<a><slot /></a>' };
const global = { stubs: { RouterLink } };
const evento = (extra = {}) => ({ id: 5, titulo: 'Torneo', subtitulo: 'Noche de campeones', categoria: 'Deportes', imagen_url: 'x.jpg', teatro_nombre: 'Arena Neza', teatro_ciudad: 'Nezahualcóyotl', fecha_hora: '2030-12-12T20:00:00', precio_desde: 300, butacas_totales: 100, butacas_disponibles: 80, ...extra });

describe('BrandLogo', () => {
    it('muestra isotipo y nombre; sin isotipo solo el nombre', () => {
        const w = mount(BrandLogo);
        expect(w.text()).toBe('KikiiTick');
        expect(w.find('svg').exists()).toBe(true);
        expect(mount(BrandLogo, { props: { conIsotipo: false } }).find('svg').exists()).toBe(false);
    });
});

describe('CategoriaPills', () => {
    it('emite la categoría elegida y marca la activa', async () => {
        const w = mount(CategoriaPills, { props: { categorias: [{ valor: 'Teatro', etiqueta: 'Teatro' }, { valor: 'StandUp', etiqueta: 'Stand Up' }], modelValue: 'Teatro' } });
        const botones = w.findAll('button');
        expect(botones.map((b) => b.text())).toEqual(['Todos los eventos', 'Teatro', 'Stand Up']);
        expect(botones[1].attributes('aria-pressed')).toBe('true');
        await botones[2].trigger('click');
        expect(w.emitted('update:modelValue')[0]).toEqual(['StandUp']);
        await botones[0].trigger('click');
        expect(w.emitted('update:modelValue')[1]).toEqual(['']);
    });
});

describe('HomeHero', () => {
    const props = { destacado: evento(), ciudades: ['Texcoco'], etiquetaDe: (v) => v };

    it('muestra la tarjeta destacada con subtítulo, recinto con ciudad, fecha, precio y las dos acciones', () => {
        const t = mount(HomeHero, { props, global }).find('[data-testid="evento-destacado"]').text();
        expect(t).toContain('Noche de campeones');
        expect(t).toContain('Arena Neza, Nezahualcóyotl');
        expect(t).toMatch(/12 dic · 20:00 hrs/);
        expect(t).toContain('$300');
        expect(t).toContain('Comprar boletos');
        expect(t).toContain('Ver detalles');
    });

    it('sin evento destacado no pinta la tarjeta y sin ciudades no ofrece el selector', () => {
        const w = mount(HomeHero, { props: { destacado: null, ciudades: [] }, global });
        expect(w.find('[data-testid="evento-destacado"]').exists()).toBe(false);
        expect(w.findAll('select')).toHaveLength(1);
    });

    it('el buscador emite texto, fecha y ciudad, y «buscar» al enviar', async () => {
        const w = mount(HomeHero, { props, global });
        await w.find('input[type="text"]').setValue('stand');
        await w.findAll('select')[0].setValue('semana');
        await w.findAll('select')[1].setValue('Texcoco');
        await w.find('form').trigger('submit');
        expect(w.emitted('update:busqueda')[0]).toEqual(['stand']);
        expect(w.emitted('update:fecha')[0]).toEqual(['semana']);
        expect(w.emitted('update:ciudad')[0]).toEqual(['Texcoco']);
        expect(w.emitted('buscar')).toHaveLength(1);
    });
});

describe('ProximoItem', () => {
    it('muestra insignia de fecha, recinto con ciudad y precio de entrada', () => {
        const t = mount(ProximoItem, { props: { evento: evento() }, global }).text();
        expect(t).toContain('dic');
        expect(t).toContain('12');
        expect(t).toContain('Arena Neza, Nezahualcóyotl');
        expect(t).toContain('$300');
    });

    it('sin precio avisa «Precio por confirmar»', () => {
        expect(mount(ProximoItem, { props: { evento: evento({ precio_desde: null }) }, global }).text()).toContain('Precio por confirmar');
    });
});

describe('EventCard', () => {
    it('muestra subtítulo y recinto con ciudad', () => {
        const t = mount(EventCard, { props: { evento: evento() } }).text();
        expect(t).toContain('Noche de campeones');
        expect(t).toContain('Arena Neza, Nezahualcóyotl');
    });

    it.each([
        [{ butacas_disponibles: 0 }, 'Agotado'],
        [{ butacas_disponibles: 5 }, 'Últimos lugares'],
        [{ butacas_disponibles: 80, precio_desde: null, fecha_hora: '2030-12-12T20:00:00' }, 'Próximamente'],
        [{ butacas_disponibles: 80 }, 'Boletos disponibles'],
    ])('la insignia de disponibilidad sale del aforo real (%j → %s)', (extra, texto) => {
        expect(mount(EventCard, { props: { evento: evento(extra) } }).text()).toContain(texto);
    });
});
