import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn(), del: vi.fn(), patch: vi.fn() };
const push = vi.fn();
const replace = vi.fn();
const query = vi.hoisted(() => ({ value: {} }));
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useToast', () => ({ useToast: () => ({ exito: vi.fn(), error: vi.fn() }) }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '7' }, query: query.value }), useRouter: () => ({ push, replace }) }));

import { CLAVE_VISTA, useFiltroEventos } from '../../composables/useFiltroEventos';
import PasoZonasTarifas from '../organizador/EventoWizard/PasoZonasTarifas.vue';
import Eventos from '../organizador/Eventos.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' }, teleport: true };
beforeEach(() => { vi.clearAllMocks(); query.value = {}; localStorage.clear(); });

describe('PasoZonasTarifas (O-05 / RF-29)', () => {
    const celda = (fila, zona = null) => ({ tipo: 'asiento', rotulo_fila: fila, zona_evento_id: zona });
    const CFG = (celdas, zonas) => ({ evento: { titulo: 'Torneo' }, zonas, celdas });
    const ZONAS = [{ id: 1, nombre: 'Ring', color: '#111111', precio_base: 300, comision_unitaria: 0, orden: 0, asientos: 1 }, { id: 2, nombre: 'Lejos', color: '#222222', precio_base: 100, comision_unitaria: 0, orden: 1, asientos: 0 }];

    it('muestra la cobertura «X de Y asignadas · Z pendientes» y el color/nombre de la zona de cada fila', async () => {
        api.get.mockResolvedValue(CFG([celda('A', 1), celda('A', 1), celda('B')], ZONAS));
        const w = mount(PasoZonasTarifas, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="cobertura-texto"]').text()).toBe('2 de 3 asignadas · 1 pendientes');
        expect(w.find('[role="progressbar"]').attributes('aria-valuenow')).toBe('2');
        const filas = w.findAll('[data-testid="fila"]');
        expect(filas[0].find('[data-testid="zona-de-fila"]').text()).toBe('Ring');
        expect(filas[1].find('[data-testid="zona-de-fila"]').text()).toBe('Sin zona');
        expect(w.text()).not.toMatch(/Cercanía|\dx\b/);
    });

    it('pinta una fila con la zona activa y anuncia la reasignación', async () => {
        api.get.mockResolvedValue(CFG([celda('A', 1), celda('B')], ZONAS));
        api.put.mockResolvedValue({});
        const w = mount(PasoZonasTarifas, { global: { stubs } });
        await flushPromises();
        await w.findAll('[data-testid="zona-elegir"]')[1].trigger('click');
        api.get.mockResolvedValue(CFG([celda('A', 2), celda('B')], ZONAS));
        await w.findAll('[data-testid="fila"] button')[0].trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/organizador/eventos/7/zonas/asignacion', { asignaciones: [{ zona_evento_id: 2, filas: ['A'] }] }, { silencioso: true });
        expect(w.find('[data-testid="aviso-zonas"]').text()).toBe('Fila A pasó de Ring a Lejos.');
    });

    it('edita una zona con PUT sin recrearla y «Orden en el mapa» se muestra desde 1', async () => {
        api.get.mockResolvedValue(CFG([celda('A', 1)], ZONAS));
        api.put.mockResolvedValue({});
        const w = mount(PasoZonasTarifas, { global: { stubs } });
        await flushPromises();
        await w.findAll('[data-testid="zona-editar"]')[0].trigger('click');
        expect(w.find('[data-testid="zona-orden"]').element.value).toBe('1');
        await w.find('[data-testid="zona-nombre"]').setValue('Ring VIP');
        await w.find('[data-testid="zona-orden"]').setValue('3');
        await w.find('[data-testid="zona-form"]').trigger('submit');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/organizador/zonas-evento/1', expect.objectContaining({ nombre: 'Ring VIP', precio_base: 300, orden: 2 }), { silencioso: true });
        expect(api.post).not.toHaveBeenCalled();
    });

    it('crea una zona nueva y valida nombre y tarifa antes de enviar', async () => {
        api.get.mockResolvedValue(CFG([celda('A')], []));
        api.post.mockResolvedValue({});
        const w = mount(PasoZonasTarifas, { global: { stubs } });
        await flushPromises();
        await w.find('[data-testid="agregar-zona"]').trigger('click');
        await w.find('[data-testid="zona-form"]').trigger('submit');
        expect(w.text()).toContain('Escribe el nombre de la zona.');
        expect(api.post).not.toHaveBeenCalled();
        await w.find('[data-testid="zona-nombre"]').setValue('Palco');
        await w.find('[data-testid="zona-precio"]').setValue('450');
        await w.find('[data-testid="zona-form"]').trigger('submit');
        await flushPromises();
        expect(api.post.mock.calls[0][0]).toBe('/api/organizador/eventos/7/zonas');
        expect(api.post.mock.calls[0][1]).toMatchObject({ nombre: 'Palco', precio_base: 450, orden: 0 });
    });

    it('con todo asignado resalta «Continuar» y lo avisa', async () => {
        api.get.mockResolvedValue(CFG([celda('A', 1)], ZONAS));
        const w = mount(PasoZonasTarifas, { global: { stubs } });
        await flushPromises();
        expect(w.text()).toContain('Todas las butacas tienen zona');
        expect(w.find('[data-testid="continuar"]').classes()).toContain('btn-cta');
        expect(w.find('[data-testid="aviso-pendientes"]').exists()).toBe(false);
    });
});

describe('useFiltroEventos (O-06 / RF-32)', () => {
    const EV = [
        { id: 1, titulo: 'Rock en la Arena', estatus: 'activo', fecha_hora: '2030-05-01T20:00:00Z', teatro: { nombre: 'Arena Norte' } },
        { id: 2, titulo: 'Stand Up', estatus: 'finalizado', fecha_hora: '2030-01-01T20:00:00Z', teatro: { nombre: 'Arena Norte' } },
        { id: 3, titulo: 'Obra', estatus: 'borrador', fecha_hora: '2030-03-01T20:00:00Z', teatro: { nombre: 'Teatro Sur' } },
        { id: 4, titulo: 'Concierto', estatus: 'activo', fecha_hora: '2030-02-01T20:00:00Z', teatro: { nombre: 'Arena Norte' } },
    ];

    it('agrupa por recinto (alfabético), por fecha y con los finalizados al final', () => {
        const { grupos } = useFiltroEventos(ref(EV));
        expect(grupos.value.map((g) => g.recinto)).toEqual(['Arena Norte', 'Teatro Sur']);
        expect(grupos.value[0].eventos.map((e) => e.id)).toEqual([4, 1, 2]);
    });

    it('busca por título o recinto sin acentos ni mayúsculas y combina con el estatus', () => {
        const f = useFiltroEventos(ref(EV));
        f.q.value = 'ARENA';
        expect(f.filtrados.value.map((e) => e.id)).toEqual([1, 2, 4]);
        f.estatus.value = 'activo';
        expect(f.filtrados.value.map((e) => e.id)).toEqual([1, 4]);
        expect(f.hayFiltros.value).toBe(true);
        f.limpiar();
        expect(f.filtrados.value).toHaveLength(4);
    });

    it('recuerda la vista en localStorage y escribe búsqueda y estatus en la URL', async () => {
        const reemplazar = vi.fn();
        const f = useFiltroEventos(ref(EV), { query: { q: 'obra', estatus: 'borrador' }, reemplazar });
        expect(f.q.value).toBe('obra');
        expect(f.estatus.value).toBe('borrador');
        f.vista.value = 'cuadricula';
        f.q.value = 'rock';
        await nextTick();
        expect(localStorage.getItem(CLAVE_VISTA)).toBe('cuadricula');
        expect(reemplazar).toHaveBeenLastCalledWith({ q: 'rock', estatus: 'borrador' });
        expect(useFiltroEventos(ref(EV)).vista.value).toBe('cuadricula');
    });
});

describe('Eventos (O-06)', () => {
    const RES = { zonas: 1, butacas: 10, butacas_sin_zona: 0, butacas_comprometidas: 0 };
    const EV = [
        { id: 1, titulo: 'Rock', estatus: 'activo', fecha_hora: '2030-05-01T20:00:00Z', imagen_url: '/i.svg', teatro: { nombre: 'Arena Norte' }, resumen: RES },
        { id: 3, titulo: 'Obra', estatus: 'borrador', fecha_hora: '2030-03-01T20:00:00Z', imagen_url: '/i.svg', teatro: { nombre: 'Teatro Sur' }, resumen: RES },
    ];

    it('agrupa por recinto con contador, busca en vivo y cambia de vista', async () => {
        api.get.mockResolvedValue(EV);
        const w = mount(Eventos, { global: { stubs } });
        await flushPromises();
        expect(w.findAll('[data-testid="grupo-recinto"]')).toHaveLength(2);
        expect(w.find('[data-testid="contador-grupo"]').text()).toContain('1 evento');
        await w.find('[data-testid="buscar-eventos"]').setValue('arena');
        expect(w.findAll('[data-testid="grupo-recinto"]')).toHaveLength(1);
        expect(w.find('[data-testid="n-eventos"]').text()).toBe('1 evento');
        await w.find('[data-testid="vista-cuadricula"]').trigger('click');
        expect(w.find('[data-testid="evento"]').attributes('data-vista')).toBe('cuadricula');
        expect(w.find('[data-testid="evento"] img').exists()).toBe(true);
        await w.find('[data-testid="buscar-eventos"]').setValue('zzz');
        expect(w.find('[data-testid="sin-resultados"]').exists()).toBe(true);
    });
});
