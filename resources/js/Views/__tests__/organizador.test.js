import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn() };
const push = vi.fn();
const toast = { exito: vi.fn(), error: vi.fn() };
let params = { id: '7' };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useToast', () => ({ useToast: () => toast }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params, query: {} }), useRouter: () => ({ push }) }));
vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async (t) => `data:image/png;base64,${btoa(t)}`) } }));

import PersonalPanel from '../../Components/organizador/PersonalPanel.vue';
import Dashboard from '../organizador/Dashboard.vue';
import EditorPlano from '../organizador/EditorPlano.vue';
import EventoPublicado from '../organizador/EventoWizard/EventoPublicado.vue';
import PasoDatos from '../organizador/EventoWizard/PasoDatos.vue';
import PasoPublicacion from '../organizador/EventoWizard/PasoPublicacion.vue';
import PasoZonasTarifas from '../organizador/EventoWizard/PasoZonasTarifas.vue';
import Eventos from '../organizador/Eventos.vue';
import Recintos from '../organizador/Recintos.vue';
import Taquillas from '../organizador/Taquillas.vue';
import VentasEvento from '../organizador/VentasEvento.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a :data-to="JSON.stringify(to)"><slot /></a>' }, teleport: true };
const err = (m, extra = {}) => Object.assign(new Error(m), extra);

beforeEach(() => { vi.clearAllMocks(); params = { id: '7' }; document.body.innerHTML = ''; });

const KPI = (extra = {}) => ({
    financieros: { ordenes: 3, boletos: 6, ingresos_brutos: 1800, comisiones_plataforma: 60, ingreso_neto: 1740, ticket_promedio: 600, boleto_promedio: 290, canales: { online: { ordenes: 2, boletos: 4, total: 1200 }, taquilla: { ordenes: 1, boletos: 2, total: 600 } } },
    perdidas: { ventas_canceladas: { ordenes: 1, boletos: 2, monto: 300 }, ventas_fallidas: { ordenes: 0, boletos: 0, monto: 0 }, reservas_expiradas: { total: 4 }, aforo_no_vendido: { boletos: 10, monto_potencial: 3000 }, costo_oportunidad_total: 3300 },
    ocupacion: { capacidad_publicada: 100, vendidos: 6, tasa_global: 6, por_recinto: [{ teatro_id: 1, nombre: 'Arena', eventos: 1, vendidos: 6, tasa_ocupacion: 6 }], por_evento: [{ evento_id: 9, titulo: 'Torneo', vendidos: 6, capacidad_publicada: 100, tasa_ocupacion: 6 }] },
    personal: { vendedores: [{ vendedor_id: 3, nombre: 'Caja Uno', ventas: 1, boletos: 2, monto_vendido: 600 }], taquillas: [], acceso: [{ usuario_id: 5, nombre: 'Puerta A', validaciones: 2 }] },
    ...extra,
});

describe('Dashboard', () => {
    const montar = async (datos) => {
        api.get.mockImplementation(async (u) => (u === '/api/organizador/dashboard' ? datos : u.endsWith('teatros') ? [{ id: 1, nombre: 'Arena' }] : [{ id: 9, titulo: 'Torneo' }]));
        const w = mount(Dashboard, { global: { stubs } });
        await flushPromises();
        return w;
    };

    it('muestra financieros, canales con taquilla sin comisión, pérdidas, ocupación y personal', async () => {
        const w = await montar(KPI());
        expect(w.text()).toContain('$1,800.00');
        expect(w.find('[data-testid="canal-taquilla"]').text()).toContain('sin comisión');
        expect(w.find('[data-testid="perdidas"]').text()).toContain('$3,300.00');
        expect(w.text()).toContain('Torneo');
        expect(w.text()).toContain('Puerta A');
    });
    it('vacío sin ventas ni eventos; error del servidor como alerta', async () => {
        const w = await montar(KPI({ financieros: { ...KPI().financieros, ordenes: 0 }, ocupacion: { ...KPI().ocupacion, por_evento: [] } }));
        expect(w.text()).toContain('Aún no hay ventas');
        api.get.mockImplementation(async (u) => { if (u === '/api/organizador/dashboard') throw err('Recinto o evento no encontrado o no autorizado.'); return []; });
        const e = mount(Dashboard, { global: { stubs } });
        await flushPromises();
        expect(e.find('[role="alert"]').text()).toContain('no autorizado');
    });
    it('al filtrar vuelve a consultar con los parámetros reales', async () => {
        const w = await montar(KPI());
        await w.find('#d-des').setValue('2030-01-01');
        await w.find('#d-eve').setValue(9);
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/api/organizador/dashboard', { params: { desde: '2030-01-01', evento_id: 9 }, silencioso: true });
    });
});

describe('Dashboard · periodos y resumen ejecutivo', () => {
    const montar = async () => {
        api.get.mockImplementation(async (u) => (u === '/api/organizador/dashboard' ? KPI() : []));
        const w = mount(Dashboard, { global: { stubs } });
        await flushPromises();
        return w;
    };
    const ultimos = () => api.get.mock.calls.filter(([u]) => u === '/api/organizador/dashboard').at(-1)[1].params;
    afterEach(() => { vi.useRealTimers(); delete window.matchMedia; });

    it('escritorio: los periodos rápidos fijan las fechas, se desmarcan al editarlas y «Limpiar filtros» restablece', async () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date(2030, 4, 15, 12));
        const w = await montar();
        const boton = (v) => w.find(`[data-periodo="${v}"]`);
        expect(boton('todo').attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-testid="limpiar"]').attributes('disabled')).toBeDefined();
        for (const [valor, desde] of [['hoy', '2030-05-15'], ['semana', '2030-05-09'], ['mes', '2030-05-01']]) {
            await boton(valor).trigger('click');
            await flushPromises();
            expect(ultimos()).toEqual({ desde, hasta: '2030-05-15' });
            expect(boton(valor).attributes('aria-pressed')).toBe('true');
        }
        await w.find('#d-des').setValue('2030-05-02');
        expect(w.findAll('[data-periodo][aria-pressed="true"]')).toHaveLength(0);
        await w.find('[data-testid="limpiar"]').trigger('click');
        await flushPromises();
        expect(ultimos()).toEqual({});
        expect(w.find('[data-testid="resumen-ejecutivo"]').exists()).toBe(false);
    });

    it('móvil: ingreso neto protagonista, 4 métricas, pérdidas en 2 columnas y barras de ocupación', async () => {
        window.matchMedia = vi.fn(() => ({ matches: true }));
        const w = await montar();
        expect(w.find('[data-testid="hero-neto"]').text()).toContain('$1,740.00');
        expect(w.findAll('[data-testid="metricas"] > article')).toHaveLength(4);
        expect(w.find('[data-testid="canal-taquilla"]').text()).toContain('sin comisión');
        expect(w.find('[data-testid="perdidas"]').text()).toContain('$3,300.00');
        expect(w.findAll('[data-segmento]').map((b) => b.text())).toEqual(['Todo', 'Hoy', '7 días', 'Mes']);
        expect(w.findAll('[role="progressbar"]')).toHaveLength(3);
        expect(w.find('[data-testid="barra-control"]').exists()).toBe(false);
    });
});

describe('Organizador móvil: Taquillas y Eventos', () => {
    beforeEach(() => { localStorage.clear(); window.matchMedia = vi.fn(() => ({ matches: true })); });
    afterEach(() => { delete window.matchMedia; });

    const CAJAS = [{ id: 1, nombre: 'Caja 1', activa: true, teatro: { nombre: 'Arena' } }, { id: 2, nombre: 'Caja 2', activa: false, teatro: { nombre: 'Foro' } }];
    const montarTaquillas = async () => {
        api.get.mockImplementation(async (u) => (u.endsWith('taquillas') ? CAJAS : u.endsWith('teatros') ? [{ id: 2, nombre: 'Arena' }] : [{ id: 8, nombre: 'Luis Perez', correo: 'luis@e.com', taquilla_id: 1 }]));
        api.put.mockResolvedValue({ correo: 'luis@e.com', password_inicial: 'Temp-999' });
        api.post.mockResolvedValue({ correo: 'ana@e.com', password_inicial: 'Temp-123' });
        const w = mount(Taquillas, { global: { stubs } });
        await flushPromises();
        return w;
    };
    const pulsar = async (w, selector) => { await w.find(selector).trigger('click'); await flushPromises(); };

    it('dos pestañas con conteo, listas sin formularios abiertos y cajero asignado en cada caja', async () => {
        const w = await montarTaquillas();
        expect(w.findAll('[role="tab"]').map((t) => t.text())).toEqual(['Taquillas físicas (2)', 'Cajeros (1)']);
        expect(w.findAll('form')).toHaveLength(0);
        expect(w.findAll('select')).toHaveLength(0);
        expect(w.findAll('[data-testid="cajero-asignado"]').map((c) => c.text())).toEqual(['Luis Perez', 'Sin cajero']);
        expect(w.find('[data-testid="persona"] [data-testid="taquilla-asignada"]').text()).toBe('Caja 1');
    });

    it('«Nueva taquilla» abre la hoja y crea; desactivar pide confirmación', async () => {
        const w = await montarTaquillas();
        await pulsar(w, '#panel-taquillas [data-testid="boton-flotante"]');
        await w.find('#alta-taquilla select').setValue(2);
        await w.find('#alta-taquilla input').setValue('Caja 3');
        await w.find('#alta-taquilla').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/organizador/taquillas', { teatro_id: 2, nombre: 'Caja 3' }, { silencioso: true });
        expect(w.find('#alta-taquilla').exists()).toBe(false);

        await pulsar(w, '[data-testid="taquilla"] [data-testid="fila-menu"]');
        await pulsar(w, '[data-accion="alternar"]');
        expect(api.put).not.toHaveBeenCalled();
        await pulsar(w, '[data-testid="confirmar"]');
        expect(api.put).toHaveBeenCalledWith('/api/organizador/taquillas/1', { activa: false }, { silencioso: true });
    });

    it('cajeros: alta en hoja con clave temporal, reasignar taquilla y restablecer con confirmación', async () => {
        const w = await montarTaquillas();
        await pulsar(w, '#panel-cajeros [data-testid="boton-flotante"]');
        await w.find('#alta-cajero input').setValue('Ana Lopez');
        await w.find('#alta-cajero input[type="email"]').setValue('ana@e.com');
        await w.find('#alta-cajero').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/organizador/cajeros', { nombre: 'Ana Lopez', correo: 'ana@e.com' }, { silencioso: true });
        expect(w.find('[data-testid="clave"]').text()).toContain('Temp-123');

        await pulsar(w, '[data-testid="persona"] [data-testid="fila-menu"]');
        expect(w.findAll('[data-accion]').map((a) => a.attributes('data-accion'))).toEqual(['asignar', 'restablecer', 'eliminar']);
        await pulsar(w, '[data-accion="asignar"]');
        await pulsar(w, '[data-taquilla="2"]');
        expect(api.put).toHaveBeenLastCalledWith('/api/organizador/cajeros/8', { taquilla_id: 2 }, { silencioso: true });

        api.put.mockClear();
        await pulsar(w, '[data-testid="persona"] [data-testid="fila-menu"]');
        await pulsar(w, '[data-accion="restablecer"]');
        expect(api.put).not.toHaveBeenCalled();
        await pulsar(w, '[data-testid="confirmar"]');
        expect(api.put).toHaveBeenCalledWith('/api/organizador/cajeros/8/contrasena', {}, { silencioso: true });
    });

    it('Eventos: una sola barra, sin botón suelto, y cuadrícula de 2 columnas recordada con acciones al tocar', async () => {
        api.get.mockResolvedValue([{ id: 1, titulo: 'Torneo', estatus: 'activo', fecha_hora: '2030-05-01T20:00:00', imagen_url: 'x.jpg', teatro: { nombre: 'Arena' }, resumen: { butacas: 100, butacas_comprometidas: 25, butacas_sin_zona: 0, zonas: 1 } }]);
        const w = mount(Eventos, { global: { stubs } });
        await flushPromises();
        expect(w.text()).not.toContain('Nuevo evento');
        expect(w.find('[data-testid="mosaico"]').exists()).toBe(false);
        await pulsar(w, '[data-testid="vista-cuadricula"]');
        expect(localStorage.getItem('kikiitick_org_events_view')).toBe('cuadricula');
        expect(w.find('[data-testid="grupo-recinto"] ul').classes()).toContain('grid-cols-2');
        expect(w.find('[data-testid="ocupacion"]').text()).toBe('25 de 100 ocupadas');
        await pulsar(w, '[data-testid="mosaico"]');
        expect(w.findAll('[data-accion]').map((a) => a.attributes('data-accion'))).toContain('ventas');
    });
});

describe('VentasEvento', () => {
    it('desglosa por zona y canal (Web vs POS 0 %) y enlaza el CSV real', async () => {
        api.get.mockResolvedValue({ evento: { titulo: 'Torneo', estatus: 'activo' }, ingresos: { brutos: 1000, neto: 900, comisiones: 100 }, canales: { online: { ordenes: 1, boletos: 2, total: 700 }, taquilla: { ordenes: 1, boletos: 1, total: 300 } }, accesos: { validados: 1, pendientes: 2 }, por_zona: [{ zona: 'Ring', precio_base: 300, capacidad: 10, vendidos: 3, reservados: 0, disponibles: 7, recaudado: 900 }] });
        const w = mount(VentasEvento, { global: { stubs } });
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/organizador/eventos/7/dashboard', { silencioso: true });
        expect(w.find('[data-testid="canal-taquilla"]').text()).toContain('0 % de comisión');
        expect(w.text()).toContain('Ring');
        expect(w.find('[data-testid="csv"]').attributes('href')).toBe('/api/organizador/eventos/7/dashboard/export');
    });
});

describe('Recintos', () => {
    it('muestra la suscripción real, sin crear recintos libres, y solicita ampliación al wizard', async () => {
        api.get.mockImplementation(async (u) => (u === '/api/suscripcion'
            ? { data: { monto_anual: 50000, comision_por_boleto: 10, vigente_desde: '2030-01-01', vigente_hasta: '2030-12-31', estatus: 'activa', dias_restantes: 200 } }
            : [{ id: 1, nombre: 'Arena', ubicacion: 'CDMX', capacidad_total: 500, butacas: 480, eventos_count: 2, layout_activo: { version: 2, tipo_escenario: 'centro', estado: 'publicado' } }]));
        const w = mount(Recintos, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="suscripcion"]').text()).toContain('$50,000.00');
        expect(w.find('[data-testid="suscripcion"]').text()).toContain('Activa');
        expect(w.text()).toContain('Solicitar ampliación');
        expect(w.text()).not.toMatch(/crear recinto|nuevo recinto/i);
        expect(w.text()).toContain('Arena 360°');
    });
    it('sin suscripción avisa que no se podrán publicar eventos', async () => {
        api.get.mockImplementation(async (u) => (u === '/api/suscripcion' ? { data: null } : []));
        const w = mount(Recintos, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="sin-suscripcion"]').exists()).toBe(true);
    });
});

describe('EditorPlano', () => {
    const lay = (extra = {}) => ({ id: 3, version: 1, filas: 2, columnas: 2, tipo_escenario: 'frontal', estado: 'borrador', editable: true, ...extra });
    const celdas = [{ fila: 0, columna: 0, tipo: 'escenario' }, { fila: 0, columna: 1, tipo: 'vacio' }, { fila: 1, columna: 0, tipo: 'asiento' }, { fila: 1, columna: 1, tipo: 'asiento' }];
    const montar = async (layout) => {
        api.get.mockImplementation(async (u) => (u.endsWith('/layouts') ? { layouts: [{ ...layout, activo: false, eventos_count: 0 }] } : { layout, celdas }));
        const w = mount(EditorPlano, { global: { stubs } });
        await flushPromises();
        return w;
    };

    it('plano editable: pinta, guarda con las celdas y publica', async () => {
        api.put.mockResolvedValue({ message: 'Layout guardado correctamente.' });
        const w = await montar(lay());
        expect(w.find('[data-testid="conteo"]').text()).toContain('2 asientos');
        await w.findAll('[role="radio"]')[3].trigger('click'); // vacío
        await w.find('[role="gridcell"][data-i="2"]').trigger('pointerdown');
        await w.find('[role="gridcell"][data-i="2"]').trigger('pointerup');
        expect(w.find('[data-testid="conteo"]').text()).toContain('1 asientos');
        await w.find('[data-testid="guardar"]').trigger('click');
        await flushPromises();
        expect(api.put.mock.calls[0][0]).toBe('/api/organizador/layouts/3');
        expect(api.put.mock.calls[0][1].celdas[2].tipo).toBe('vacio');
    });

    it('plano congelado: bloquea la edición y ofrece clonar (POST clonar)', async () => {
        const w = await montar(lay({ editable: false, estado: 'publicado', congelado: true }));
        expect(w.find('[data-testid="bloqueado"]').exists()).toBe(true);
        expect(w.find('[data-testid="guardar"]').exists()).toBe(false);
        expect(w.find('[role="radiogroup"]').exists()).toBe(false);
        api.post.mockResolvedValue({ message: 'Nueva versión creada en borrador.', layout: lay({ id: 4, version: 2 }) });
        await w.find('[data-testid="clonar"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/organizador/layouts/3/clonar', {}, { silencioso: true });
    });
});

describe('Eventos', () => {
    const EV = (id, c) => ({ id, titulo: `Evento ${id}`, estatus: 'activo', fecha_hora: '2030-01-01T20:00:00', teatro: { nombre: 'Arena' }, resumen: { zonas: 1, butacas: 10, butacas_sin_zona: 0, butacas_comprometidas: c } });
    it('con butacas vendidas bloquea eliminar (RN-14) y lo explica', async () => {
        api.get.mockResolvedValue([EV(1, 3), EV(2, 0)]);
        const w = await (async () => { const x = mount(Eventos, { global: { stubs } }); await flushPromises(); return x; })();
        expect(w.find('[data-testid="bloqueo"]').text()).toContain('3 butacas reservadas o vendidas');
        expect(w.find('button[aria-label="Eliminar Evento 1"]').attributes('disabled')).toBeDefined();
        expect(w.find('button[aria-label="Eliminar Evento 2"]').attributes('disabled')).toBeUndefined();
    });
    it('finaliza un evento activo con PATCH de estatus', async () => {
        api.get.mockResolvedValue([EV(1, 0)]);
        api.patch.mockResolvedValue({});
        const w = mount(Eventos, { global: { stubs }, attachTo: document.body });
        await flushPromises();
        await w.findAll('button').find((b) => b.text() === 'Finalizar').trigger('click');
        await flushPromises();
        [...document.querySelectorAll('button')].filter((b) => b.textContent.trim() === 'Finalizar').at(-1).click();
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith('/api/organizador/eventos/1/estatus', { estatus: 'finalizado' }, { silencioso: true });
    });
});

describe('Wizard de evento', () => {
    it('PasoDatos valida (fecha futura, tope 7 por orden R-06) y crea con la API real', async () => {
        params = {};
        api.get.mockImplementation(async (u) => (u === '/api/catalogos' ? { categorias: [{ valor: 'Concierto', etiqueta: 'Concierto' }], limites: { max_boletos_por_orden: 7 }, clasificaciones: ['Público general', '+12'] } : [{ id: 1, nombre: 'Arena', layout_activo: { id: 2 } }, { id: 2, nombre: 'Sin plano', layout_activo: null }]));
        const w = mount(PasoDatos, { global: { stubs } });
        await flushPromises();
        expect(w.findAll('select')[0].findAll('option')).toHaveLength(2); // solo recintos con plano
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('Elige el recinto.');
        await w.findAll('select')[0].setValue(1);
        await w.find('input[maxlength="255"]').setValue('Torneo');
        await w.findAll('select')[1].setValue('Concierto');
        await w.find('input[type="datetime-local"]').setValue('2020-01-01T10:00');
        await w.find('input[max="7"]').setValue(9);
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('posterior a la fecha actual');
        expect(w.text()).toContain('Entre 1 y 7 boletos por persona.');
        expect(api.post).not.toHaveBeenCalled();
        await w.find('input[type="datetime-local"]').setValue('2099-01-01T10:00');
        await w.find('input[max="7"]').setValue(5);
        await w.find('input[maxlength="160"]').setValue('Noche de campeones');
        await w.find('input[max="1440"]').setValue(150);
        await w.findAll('select')[2].setValue('+12');
        api.post.mockResolvedValue({ evento: { id: 12 } });
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post.mock.calls[0][1]).toMatchObject({ teatro_id: 1, titulo: 'Torneo', categoria: 'Concierto', max_boletos_por_orden: 5, apertura_puertas_minutos: 60, subtitulo: 'Noche de campeones', duracion_minutos: 150, clasificacion: '+12' });
        expect(push).toHaveBeenCalledWith({ name: 'EventoZonas', params: { id: 12 } });
    });

    const CFG = (zonas = [], celdas = null) => ({ evento: { titulo: 'Torneo' }, zonas, celdas: celdas ?? [{ tipo: 'asiento', rotulo_fila: 'A', zona_evento_id: null }, { tipo: 'asiento', rotulo_fila: 'A', zona_evento_id: null }, { tipo: 'asiento', rotulo_fila: 'B', zona_evento_id: null }] });
    it('PasoPublicacion deshabilita publicar con requisitos pendientes y publica cuando se cumplen', async () => {
        api.get.mockResolvedValue({ publicable: false, items: [{ clave: 'zonas', titulo: 'Zonas', ok: true, detalle: 'ok' }, { clave: 'sin_zona', titulo: 'Butacas', ok: false, detalle: 'Faltan 3' }] });
        const w = mount(PasoPublicacion, { global: { stubs } });
        await flushPromises();
        expect(w.findAll('[data-testid="item"]')).toHaveLength(2);
        expect(w.find('[data-testid="publicar"]').attributes('disabled')).toBeDefined();
        api.get.mockResolvedValue({ publicable: true, items: [{ clave: 'zonas', titulo: 'Zonas', ok: true, detalle: 'ok' }] });
        const w2 = mount(PasoPublicacion, { global: { stubs } });
        await flushPromises();
        api.post.mockResolvedValue({});
        await w2.find('[data-testid="publicar"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/organizador/eventos/7/publicar', {}, { silencioso: true });
        expect(push).toHaveBeenCalledWith({ name: 'EventoPublicado', params: { id: '7' } });
    });

    it('EventoPublicado muestra el enlace público y su QR hecho en el navegador', async () => {
        const w = mount(EventoPublicado, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="enlace"]').text()).toMatch(/\/evento\/7$/);
        expect(w.find('img[alt^="Código QR"]').exists()).toBe(true);
    });
});

describe('Personal y taquillas', () => {
    it('crear un cajero muestra su contraseña temporal una sola vez y reinicia el formulario', async () => {
        api.get.mockResolvedValue([]);
        api.post.mockResolvedValue({ correo: 'c@e.com', password_inicial: 'Temp-123' });
        const w = mount(PersonalPanel, { props: { titulo: 'Cajeros', url: '/api/organizador/cajeros', tipo: 'cajero', taquillas: [{ id: 4, nombre: 'Caja 1' }] }, global: { stubs } });
        await flushPromises();
        await w.findAll('input')[0].setValue('Luis Perez');
        await w.find('input[type="email"]').setValue('c@e.com');
        await w.find('select').setValue('4');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/organizador/cajeros', { nombre: 'Luis Perez', correo: 'c@e.com', taquilla_id: 4 }, { silencioso: true });
        expect(w.find('[data-testid="clave"]').text()).toContain('Temp-123');
        await w.find('[data-testid="clave"] button').trigger('click');
        expect(w.find('[data-testid="clave"]').exists()).toBe(false);
    });
    it('personal de puerta se activa/desactiva y no se elimina', async () => {
        api.get.mockResolvedValue([{ id: 8, nombre: 'Puerta A', correo: 'p@e.com', activo: true }]);
        api.put.mockResolvedValue({});
        const w = mount(PersonalPanel, { props: { titulo: 'Puerta', url: '/api/organizador/personal-acceso', tipo: 'acceso' }, global: { stubs } });
        await flushPromises();
        expect(w.find('button[aria-label^="Eliminar"]').exists()).toBe(false);
        await w.findAll('button').find((b) => b.text().includes('Desactivar')).trigger('click');
        expect(api.put).toHaveBeenCalledWith('/api/organizador/personal-acceso/8', { activo: false }, { silencioso: true });
    });
    it('Taquillas lista cajas físicas y crea una con recinto y nombre', async () => {
        api.get.mockImplementation(async (u) => (u.endsWith('taquillas') ? [{ id: 1, nombre: 'Caja 1', activa: true, teatro: { nombre: 'Arena' } }] : u.endsWith('teatros') ? [{ id: 2, nombre: 'Arena' }] : []));
        api.post.mockResolvedValue({});
        const w = mount(Taquillas, { global: { stubs } });
        await flushPromises();
        expect(w.findAll('[data-testid="taquilla"]')).toHaveLength(1);
        await w.find('select').setValue(2);
        await w.find('input[placeholder="Caja 1"]').setValue('Caja 2');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/organizador/taquillas', { teatro_id: 2, nombre: 'Caja 2' }, { silencioso: true });
    });
});

describe('Recintos en móvil: compacto', () => {
    const teatro = (id, nombre, extra = {}) => ({ id, nombre, ubicacion: `Calle ${id}, Texcoco`, capacidad_total: 400, butacas: 324, eventos_count: 2, layout_activo: { version: 1, tipo_escenario: 'frontal', estado: 'publicado' }, ...extra });
    const SUS = { estatus: 'activa', monto_anual: 50000, comision_porcentaje: 6, vigente_desde: '2026-11-22', vigente_hasta: '2027-11-22', dias_restantes: 358 };
    const montar = async (teatros) => {
        api.get.mockImplementation(async (u) => (u === '/api/suscripcion' ? { data: SUS } : teatros));
        const w = mount(Recintos, { global: { stubs: { RouterLink: { props: ['to'], template: '<a :data-ruta="to.name" :data-id="to.params?.id"><slot /></a>' } } } });
        await flushPromises();

        return w;
    };
    beforeEach(() => { window.matchMedia = vi.fn(() => ({ matches: true })); });
    afterEach(() => { delete window.matchMedia; });

    it('la suscripción es una franja que despliega monto y vigencia bajo demanda', async () => {
        const w = await montar([teatro(1, 'Foro Uno')]);
        const s = w.find('[data-testid="suscripcion"]');
        expect(s.find('[data-testid="resumen-suscripcion"]').text()).toBe('358 días restantes · 6 % de comisión');
        expect(s.text()).toContain('Activa');
        expect(s.text()).not.toContain('$50,000.00');
        await s.find('[data-testid="ver-suscripcion"]').trigger('click');
        expect(s.text()).toContain('$50,000.00');
        const v = s.find('[data-testid="vigencia"]');
        expect(v.text()).toBe('22 nov 2026 – 22 nov 2027');
        expect(v.classes()).toEqual(expect.arrayContaining(['text-xs', 'font-medium', 'tabular', 'whitespace-nowrap']));
    });

    it('cada recinto es una fila que abre su plano, sin botón repetido ni «ampliación» suelta', async () => {
        const w = await montar([teatro(1, 'Foro Uno'), teatro(2, 'Arena Dos', { layout_activo: { version: 2, tipo_escenario: 'centro', estado: 'publicado' }, eventos_count: 1 }), teatro(3, 'Sin Plano', { layout_activo: null, butacas: 0 })]);
        expect(w.find('[data-testid="conteo-recintos"]').text()).toBe('Tus recintos (3)');
        const filas = w.findAll('[data-testid="recinto"] > a');
        expect(filas.map((a) => [a.attributes('data-ruta'), a.attributes('data-id')])).toEqual([['OrganizadorEditorPlano', '1'], ['OrganizadorEditorPlano', '2'], ['OrganizadorEditorPlano', '3']]);
        expect(filas[0].text()).toContain('324 butacas · 2 eventos');
        expect(filas[1].text()).toContain('Arena 360°');
        expect(filas[1].text()).toContain('324 butacas · 1 evento');
        expect(filas[2].text()).toContain('Sin plano publicado');
        expect(w.text()).not.toContain('Solicitar ampliación');
        expect(w.text()).not.toContain('Editar plano');
        expect(w.find('[data-testid="buscador"]').exists()).toBe(false);
    });

    it('con más de 3 recintos aparece el buscador (sin distinguir acentos)', async () => {
        const w = await montar([teatro(1, 'Foro Uno'), teatro(2, 'Teatro Metropólitan'), teatro(3, 'Tres'), teatro(4, 'Cuatro')]);
        await w.find('[data-testid="buscador"]').setValue('metropolitan');
        expect(w.findAll('[data-testid="recinto"]')).toHaveLength(1);
        await w.find('[data-testid="buscador"]').setValue('zzz');
        expect(w.find('[data-testid="sin-resultados"]').exists()).toBe(true);
    });
});

