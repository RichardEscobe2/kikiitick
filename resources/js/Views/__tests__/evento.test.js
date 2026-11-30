import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn() };
const push = vi.fn();
const openAuthModal = vi.fn();
const autenticado = ref(true);

vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ isAuthenticated: autenticado }) }));
vi.mock('../../composables/useAuthModal', () => ({ useAuthModal: () => ({ openAuthModal }) }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '7' }, query: {} }), useRouter: () => ({ push }) }));

import { useReserva } from '../../composables/useReserva';
import EventoLanding from '../EventoLanding.vue';
import SeatMap from '../../Components/SeatMap.vue';

const MAPA = (extra = {}) => ({
    evento: { id: 7, titulo: 'Torneo Estelar', descripcion: 'Lucha', categoria: 'Deportes', imagen_url: 'x.jpg', fecha_hora: '2030-12-12T20:00:00', comision_por_boleto: 12, max_boletos_por_orden: 3, apertura_puertas_minutos: 90, ...extra },
    teatro: { id: 1, nombre: 'Arena Neza', ubicacion: 'Neza', tipo_escenario: 'centro' },
    zonas: [{ id: 1, nombre_zona: 'Ring', precio_base: 300, comision_unitaria: 5 }],
    asientos: [1, 2, 3, 4].map((n) => ({ id: n, fila: 'A', numero: n, estatus: 'disponible', zona_evento_id: 1, precio_base: 300, tipo: 'asiento' })),
});

// SeatMap simplificado: un botón por butaca que emite toggle (el mapa real tiene sus propias pruebas).
const SeatMapStub = { props: ['asientos', 'seleccionados', 'bloqueado'], emits: ['toggle'], template: '<div><button v-for="a in asientos" :key="a.id" type="button" :data-asiento="a.id" @click="$emit(\'toggle\', a)">{{ a.numero }}</button></div>' };
const stubs = { SeatMap: SeatMapStub, RouterLink: { props: ['to'], template: '<a><slot /></a>' } };

async function montar() {
    const w = mount(EventoLanding, { global: { stubs } });
    await flushPromises();

    return w;
}
const elegir = async (w, ...ids) => { for (const id of ids) await w.find(`[data-asiento="${id}"]`).trigger('click'); };

describe('EventoLanding · regreso a la cartelera (F1-07)', () => {
    beforeEach(() => { vi.clearAllMocks(); sessionStorage.clear(); api.get.mockResolvedValue(MAPA()); });

    it('ofrece un botón claro con flecha, objetivo táctil de 44 px y en su propia fila sobre el título', async () => {
        const w = await montar();
        const volver = w.find('[data-testid="volver-cartelera"]');
        expect(volver.text()).toBe('Todos los eventos');
        expect(volver.text()).not.toContain('←');
        expect(volver.find('svg').exists()).toBe(true);
        expect(volver.classes()).toEqual(expect.arrayContaining(['min-h-11', 'rounded-full', 'text-sm']));
        const cabecera = w.find('header');
        expect(cabecera.element.children[cabecera.element.children.length - 1].firstElementChild.contains(volver.element)).toBe(true);
        expect(w.find('h1').element.parentElement.contains(volver.element)).toBe(false);
    });
});

describe('EventoLanding', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        sessionStorage.clear();
        useReserva().limpiar();
        autenticado.value = true;
        api.get.mockResolvedValue(MAPA());
    });

    it('muestra el evento con su precio desde y la apertura de puertas real', async () => {
        const w = await montar();
        expect(w.find('h1').text()).toBe('Torneo Estelar');
        expect(w.text()).toContain('$300.00');
        expect(w.text()).toContain('Puertas 90 min antes');
        expect(api.get).toHaveBeenCalledWith('/api/eventos/7/mapa', { silencioso: true });
    });

    it('la ficha muestra subtítulo, clasificación, duración, ciudad, hora de puertas y teléfono de taquilla', async () => {
        api.get.mockResolvedValue(MAPA({ subtitulo: 'Noche de campeones', clasificacion: '+12', duracion_minutos: 150 }));
        api.get.mockResolvedValue({ ...MAPA({ subtitulo: 'Noche de campeones', clasificacion: '+12', duracion_minutos: 150 }), teatro: { id: 1, nombre: 'Arena Neza', ubicacion: 'Av. Chimalhuácatl s/n', ciudad: 'Nezahualcóyotl', telefono: '55 5790 1100' } });
        const w = await montar();
        expect(w.find('[data-testid="subtitulo"]').text()).toBe('Noche de campeones');
        expect(w.find('[data-testid="clasificacion"]').text()).toBe('+12');
        const ficha = w.find('[data-testid="ficha-evento"]').text();
        expect(ficha).toContain('Arena Neza');
        expect(ficha).toContain('Av. Chimalhuácatl s/n, Nezahualcóyotl');
        expect(ficha).toContain('2 h 30 min');
        expect(ficha).toContain('Puertas a las 18:30 hrs');
        expect(w.find('a[href="tel:5557901100"]').text()).toBe('55 5790 1100');
    });

    it('sin datos opcionales la ficha solo muestra recinto y fecha (no inventa duración ni clasificación)', async () => {
        const w = await montar();
        const ficha = w.find('[data-testid="ficha-evento"]').text();
        expect(ficha).not.toMatch(/Duración|Clasificación/);
        expect(w.find('[data-testid="subtitulo"]').exists()).toBe(false);
    });

    it('el desglose suma precio y cargo por servicio (fijo del evento + el de la zona)', async () => {
        const w = await montar();
        await elegir(w, 1, 2);
        expect(w.text()).toContain('$600.00');           // subtotal
        expect(w.text()).toContain('$34.00');            // 2 × (12 + 5)
        expect(w.text()).toContain('$634.00 MXN');       // total
    });

    it('respeta el tope por orden que fija el evento (no un 7 fijo)', async () => {
        const w = await montar();
        await elegir(w, 1, 2, 3, 4);
        expect(w.text()).toMatch(/hasta 3 boletos por persona/i);
        expect(w.text()).toContain('0 / 3'.replace('0', '3'));
    });

    it('quitar una butaca la saca de la selección', async () => {
        const w = await montar();
        await elegir(w, 1, 2);
        await w.find('[aria-label^="Quitar asiento"]').trigger('click');
        expect(w.text()).toContain('1 / 3');
    });

    it('un invitado que reserva ve el acceso rápido y NO se llama a la API todavía', async () => {
        autenticado.value = false;
        const w = await montar();
        await elegir(w, 1);
        await w.findAll('button').find((b) => b.text().includes('Reservar')).trigger('click');
        expect(openAuthModal).toHaveBeenCalledTimes(1);
        expect(api.post).not.toHaveBeenCalled();
    });

    it('ya no pinta su propia barra de reserva: el aviso es el banner global del layout', async () => {
        const w = await montar();
        await elegir(w, 1);
        useReserva().iniciar(7, [{ id: 1 }], 'Torneo Estelar');
        await flushPromises();
        expect(w.text()).not.toContain('Continuar al pago');
        expect(w.text()).not.toMatch(/asiento\(s\) apartado/);
    });

    it('con sesión reserva, inicia la reserva de 5 minutos y va al checkout', async () => {
        api.post.mockResolvedValue({ expira_en: 'x', tiempo_limite_seg: 300 });
        const w = await montar();
        await elegir(w, 1, 2);
        await w.findAll('button').find((b) => b.text().includes('Reservar')).trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/boletos/reservar', { evento_id: 7, asiento_ids: [1, 2] }, { silencioso: true, sesion: false });
        expect(useReserva().reserva.asientos).toHaveLength(2);
        expect(push).toHaveBeenCalledWith({ name: 'EventoCheckout', params: { id: '7' } });
    });

    it('si otro comprador se llevó la butaca: avisa y recarga la disponibilidad', async () => {
        api.post.mockRejectedValue(Object.assign(new Error('Uno o más asientos seleccionados ya fueron apartados o vendidos.'), { status: 422 }));
        const w = await montar();
        await elegir(w, 1);
        await w.findAll('button').find((b) => b.text().includes('Reservar')).trigger('click');
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('ya fueron apartados');
        expect(api.get).toHaveBeenCalledTimes(2);
        expect(push).not.toHaveBeenCalled();
    });

    it('una sesión caducada al reservar vuelve a pedir acceso sin perder la selección', async () => {
        api.post.mockRejectedValue(Object.assign(new Error('x'), { status: 401 }));
        const w = await montar();
        await elegir(w, 1);
        await w.findAll('button').find((b) => b.text().includes('Reservar')).trigger('click');
        await flushPromises();
        expect(openAuthModal).toHaveBeenCalled();
        expect(w.text()).toContain('1 / 3');
    });

    it('si no carga el evento lo explica como alerta y ofrece volver', async () => {
        api.get.mockRejectedValue(Object.assign(new Error('Evento no encontrado.'), { status: 404 }));
        const w = await montar();
        expect(w.find('[role="alert"]').text()).toBe('Evento no encontrado.');
        expect(w.text()).toContain('Volver al Inicio');
    });

    it('no usa emojis como iconos ni promete algo que no existe', async () => {
        const texto = (await montar()).text();
        expect(texto).not.toMatch(/[\u{1F300}-\u{1FAFF}]/u);
        expect(texto).not.toMatch(/wallet|nfc|24\/7/i);
    });
});

describe('Evento en móvil: pantalla enfocada con pestañas', () => {
    beforeEach(() => {
        vi.clearAllMocks(); sessionStorage.clear(); useReserva().limpiar(); autenticado.value = true;
        window.matchMedia = vi.fn(() => ({ matches: true }));
        api.get.mockResolvedValue(MAPA({ subtitulo: 'Noche de campeones', clasificacion: '+12', duracion_minutos: 120 }));
    });
    afterEach(() => { delete window.matchMedia; document.body.innerHTML = ''; });

    it('cabecera compacta sin «Todos los eventos» y «Asientos» activa por defecto', async () => {
        const w = await montar();
        expect(w.find('[data-testid="volver-cartelera"]').exists()).toBe(false);
        const cab = w.find('[data-testid="cabecera-compacta"]');
        expect(cab.find('h1').text()).toBe('Torneo Estelar');
        expect(cab.find('img').classes()).toContain('size-16');
        expect(cab.find('[data-testid="fecha-corta"]').text()).toBe('Jue 12 dic · 20:00 hrs');
        expect(cab.text()).toContain('Arena Neza');
        expect(w.findAll('[role="tab"]').map((t) => [t.text(), t.attributes('aria-selected')])).toEqual([['Asientos', 'true'], ['Información', 'false']]);
        expect(w.find('#panel-info').exists()).toBe(false);
        expect(w.text()).not.toContain('Acerca del evento');
        expect(w.findAll('aside')).toHaveLength(0);
    });

    it('«Información» agrupa portada, datos, descripción y recinto; el plano conserva la selección al volver', async () => {
        const w = await montar();
        await elegir(w, 1);
        await w.find('[data-segmento="info"]').trigger('click');
        const info = w.find('#panel-info');
        expect(info.find('[data-testid="clasificacion"]').text()).toBe('+12');
        expect(info.find('[data-testid="subtitulo"]').text()).toBe('Noche de campeones');
        expect(info.find('[data-testid="ficha-evento"]').text()).toContain('2 h');
        expect(info.text()).toContain('Acerca del evento');
        expect(info.find('[data-testid="info-recinto"] a[target="_blank"]').text()).toBe('Ver en mapa');
        expect(w.find('#panel-asientos').attributes('style')).toContain('display: none');
        await w.find('[data-segmento="asientos"]').trigger('click');
        expect(w.find('[data-testid="ver-seleccion"]').text()).toContain('1 / 3 asientos');
    });

    it('la barra inferior reserva desde cualquier pestaña', async () => {
        api.post.mockResolvedValue({});
        const w = await montar();
        await elegir(w, 1, 2);
        await w.find('[data-segmento="info"]').trigger('click');
        await w.find('[data-testid="reservar-movil"]').trigger('click');
        await flushPromises();
        expect(api.post.mock.calls[0][1]).toEqual({ evento_id: 7, asiento_ids: [1, 2] });
    });
});

describe('SeatMap compacto: leyenda que resalta zonas', () => {
    const zonas = [{ id: 1, nombre_zona: 'Ring', precio_base: 300, color_bg: '#8b5cf6' }, { id: 2, nombre_zona: 'Gradas', precio_base: 150, color_bg: '#2563eb' }];
    const asientos = [1, 2].map((n) => ({ id: n, fila: 'A', numero: n, estatus: 'disponible', zona_evento_id: n, precio_base: 100, tipo: 'asiento' }));
    const butacas = (w) => w.findAll('button[aria-pressed]').filter((b) => b.attributes('aria-label')?.startsWith('Fila'));

    it('atenúa las demás zonas sin impedir elegirlas, y se puede quitar el resaltado', async () => {
        const w = mount(SeatMap, { props: { asientos, zonas, compacto: true } });
        const ring = w.find('[data-testid="leyenda-compacta"] [data-zona="1"]');
        expect(ring.text()).toContain('Ring');
        expect(ring.text()).toContain('$300.00');
        await ring.trigger('click');
        expect(butacas(w).map((b) => b.classes().includes('opacity-25'))).toEqual([false, true]);
        expect(butacas(w)[1].attributes('disabled')).toBeUndefined();
        await ring.trigger('click');
        expect(butacas(w).some((b) => b.classes().includes('opacity-25'))).toBe(false);
    });

    it('sin «compacto» (escritorio y taquilla) no cambia', () => {
        const w = mount(SeatMap, { props: { asientos, zonas } });
        expect(w.find('[data-testid="leyenda-compacta"]').exists()).toBe(false);
        expect(w.text()).toContain('Elige tus asientos');
    });
});
