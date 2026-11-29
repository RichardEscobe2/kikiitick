import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
const push = vi.fn();
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '3' }, query: {} }), useRouter: () => ({ push }) }));
const usuario = vi.hoisted(() => ({ value: { rol: 'vendedor' } }));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ user: usuario }) }));
vi.mock('jsqr', () => ({ default: vi.fn() }));

import { estadoAcceso } from '../../utils/accesoEstados';
import Escaner from '../puerta/Escaner.vue';
import Selector from '../pos/Selector.vue';
import Venta from '../pos/Venta.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' }, SeatMap: { props: ['asientos', 'seleccionados'], emits: ['toggle'], template: '<div><button v-for="a in asientos" :key="a.id" type="button" :data-seat="a.id" @click="$emit(\'toggle\', a)">{{ a.etiqueta }}</button></div>' } };
beforeEach(() => vi.clearAllMocks());

describe('POS · selector', () => {
    const CTX = { taquilla: { id: 1, nombre: 'Caja 1', recinto: { nombre: 'Arena' } }, eventos: [
        { id: 3, titulo: 'Torneo', fecha_hora: '2030-01-01T20:00:00', disponibles: 40, precio_desde: 200, recinto: { id: 1, nombre: 'Arena' } },
        { id: 4, titulo: 'Concierto', fecha_hora: '2030-01-02T20:00:00', disponibles: 10, precio_desde: null, recinto: { id: 1, nombre: 'Arena' } }] };
    it('muestra la caja, agrupa por recinto, filtra y abre la venta', async () => {
        api.get.mockResolvedValue(CTX);
        const w = mount(Selector, { global: { stubs } });
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/pos/contexto', { silencioso: true });
        expect(w.find('[data-testid="taquilla"]').text()).toContain('Caja 1');
        expect(w.findAll('[data-testid="evento"]')).toHaveLength(2);
        await w.find('#busq').setValue('conci');
        expect(w.findAll('[data-testid="evento"]')).toHaveLength(1);
        await w.find('button[aria-label^="Vender boletos de Concierto"]').trigger('click');
        expect(push).toHaveBeenCalledWith({ name: 'POSVenta', params: { id: 4 } });
    });
    it('error de contexto (p. ej. cajero sin taquilla) se anuncia', async () => {
        api.get.mockRejectedValue(Object.assign(new Error('No tienes una taquilla activa asignada.'), { status: 403 }));
        const w = mount(Selector, { global: { stubs } });
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('taquilla');
    });
});

describe('POS · selector: Lista | Cuadrícula', () => {
    const CTX = { taquilla: null, eventos: [
        { id: 3, titulo: 'Torneo', categoria: 'Deportes', imagen_url: 'x.jpg', fecha_hora: '2030-12-02T20:00:00', disponibles: 40, precio_desde: 200, recinto: { id: 1, nombre: 'Arena' } },
        { id: 4, titulo: 'Concierto', categoria: 'Concierto', imagen_url: null, fecha_hora: '2030-12-03T20:00:00', disponibles: 0, precio_desde: null, recinto: { id: 2, nombre: 'Foro' } },
        { id: 5, titulo: 'Obra', categoria: 'Teatro', imagen_url: null, fecha_hora: '2030-12-04T20:00:00', disponibles: 8, precio_desde: 90, recinto: { id: 2, nombre: 'Foro' } }] };
    let montado;
    const montar = async () => { api.get.mockResolvedValue(CTX); montado = mount(Selector, { global: { stubs } }); await flushPromises(); return montado; };
    const vistas = (w) => w.findAll('[data-testid="evento"]').map((x) => x.attributes('data-vista'));
    afterEach(() => { montado?.unmount(); localStorage.clear(); });

    it('lista por defecto, agrupada por recinto, con «Vender»', async () => {
        const w = await montar();
        expect(vistas(w)).toEqual(['lista', 'lista', 'lista']);
        expect(w.find('[data-testid="vista-lista"]').attributes('aria-checked')).toBe('true');
        expect(w.findAll('h2').map((h) => h.text())).toEqual(['Arena', 'Foro']);
        expect(w.text()).toContain('40 disponibles');
    });

    it('cuadrícula de 2 columnas (3 en escritorio) con portada, fecha, disponibilidad, precio y «Vender»', async () => {
        const w = await montar();
        await w.find('[data-testid="vista-cuadricula"]').trigger('click');
        await flushPromises();
        expect(vistas(w)).toEqual(['cuadricula', 'cuadricula', 'cuadricula']);
        expect(w.find('ul').classes()).toEqual(expect.arrayContaining(['grid-cols-2', 'gap-2.5', 'escritorio:grid-cols-3']));
        expect(w.findAll('[data-testid="disponibilidad"]').map((d) => [d.text(), d.classes().find((c) => c.startsWith('badge-'))])).toEqual([['40 libres', 'badge-ok'], ['Agotado', 'badge-danger'], ['8 libres', 'badge-warn']]);
        expect(w.findAll('[data-testid="precio"]').map((p) => p.text())).toEqual(['Desde $200.00', 'Sin precio', 'Desde $90.00']);
        expect(w.findAll('[data-testid="portada"]')[1].classes()).toContain('from-indigo-500');
        await w.find('button[aria-label="Vender boletos de Obra"]').trigger('click');
        expect(push).toHaveBeenCalledWith({ name: 'POSVenta', params: { id: 5 } });
    });

    it('recuerda la vista', async () => {
        let w = await montar();
        await w.find('[data-testid="vista-cuadricula"]').trigger('click');
        await flushPromises();
        expect(localStorage.getItem('kikiitick_pos_view')).toBe('cuadricula');
        w.unmount();
        w = await montar();
        expect(vistas(w)[0]).toBe('cuadricula');
    });
});

describe('POS · venta', () => {
    const MAPA = { evento: { id: 3, titulo: 'Torneo', fecha_hora: '2030-01-01T20:00:00', max_boletos_por_orden: 2 }, teatro: { nombre: 'Arena' }, zonas: [{ id: 1, nombre_zona: 'Ring', color: '#111' }],
        asientos: [1, 2, 3].map((n) => ({ id: n, etiqueta: `A${n}`, zona_evento_id: 1, precio_base: 100 * n, estatus: 'disponible' })) };
    const montar = async () => { api.get.mockResolvedValue(MAPA); const w = mount(Venta, { global: { stubs } }); await flushPromises(); return w; };

    it('total sin cargo por servicio (R-01), cambio en vivo y tope por orden', async () => {
        const w = await montar();
        await w.find('[data-seat="1"]').trigger('click');
        await w.find('[data-seat="2"]').trigger('click');
        await w.find('[data-seat="3"]').trigger('click');
        expect(w.text()).toContain('Máximo 2 boletos por venta.');
        expect(w.find('[data-testid="comision"]').text()).toBe('$0.00');
        expect(w.find('[data-testid="total"]').text()).toBe('$300.00 MXN');
        await w.find('#rec').setValue('250');
        expect(w.find('[data-testid="cambio"]').text()).toBe('Faltan $50.00');
        expect(w.find('[data-testid="vender"]').attributes('disabled')).toBeDefined();
        await w.find('#rec').setValue('500');
        expect(w.find('[data-testid="cambio"]').text()).toBe('Cambio: $200.00');
    });

    it('exige correo; cobra, muestra el comprobante imprimible y permite nueva venta', async () => {
        const w = await montar();
        await w.find('[data-seat="1"]').trigger('click');
        await w.find('#rec').setValue('100');
        expect(w.find('[data-testid="vender"]').attributes('disabled')).toBeDefined(); // falta correo
        await w.find('#mail').setValue('cliente@e.com');
        api.post.mockResolvedValue({ folio: 'KT-000009', fecha_venta: '2030-01-01T10:00:00Z', metodo_pago: 'efectivo', total: 100, monto_neto: 100, total_comisiones: 0, boletos: [{ numero_control: 'C-1', seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 1 }] });
        await w.find('[data-testid="vender"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/boletos/comprar-pos', { evento_id: 3, asiento_ids: [1], metodo_pago: 'efectivo', cliente_email: 'cliente@e.com' }, { silencioso: true });
        const r = w.find('[data-testid="recibo"]');
        expect(r.text()).toContain('KT-000009');
        expect(r.text()).toContain('Cargo por servicio');
        expect(r.text()).toContain('$0.00');
        const imprimir = vi.spyOn(window, 'print').mockImplementation(() => {});
        await w.find('[data-testid="imprimir"]').trigger('click');
        expect(imprimir).toHaveBeenCalled();
        await w.find('[data-testid="nueva"]').trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="recibo"]').exists()).toBe(false);
    });

    it('si el servidor rechaza (asiento ya vendido, alcance) muestra su mensaje y refresca el mapa', async () => {
        const w = await montar();
        await w.find('[data-seat="1"]').trigger('click');
        await w.find('#mail').setValue('c@e.com');
        await w.find('#rec').setValue('100');
        api.post.mockRejectedValue(Object.assign(new Error('Algunos asientos ya no están disponibles.'), { status: 409 }));
        api.get.mockClear();
        await w.find('[data-testid="vender"]').trigger('click');
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('ya no están disponibles');
        expect(api.get).toHaveBeenCalled();
    });

    it('con tarjeta física no pide efectivo recibido', async () => {
        const w = await montar();
        await w.find('[data-seat="1"]').trigger('click');
        await w.find('#mail').setValue('c@e.com');
        await w.findAll('[role="radio"]')[1].trigger('click');
        expect(w.find('#rec').exists()).toBe(false);
        expect(w.find('[data-testid="vender"]').attributes('disabled')).toBeUndefined();
    });
});

describe('Escáner de puerta', () => {
    const rechazo = (resultado, message, status, boleto) => Object.assign(new Error(message), { status, original: { response: { data: { resultado, message, boleto } } } });
    const montar = async () => { api.get.mockResolvedValue([{ id: 3, titulo: 'Torneo' }]); const w = mount(Escaner, { global: { stubs } }); await flushPromises(); return w; };
    const escanear = async (w, codigo = 'TOKEN') => { await w.find('#cod').setValue(codigo); await w.find('form').trigger('submit'); await flushPromises(); };

    it('boleto válido: feedback verde con zona, fila, asiento y folio; limpia el campo', async () => {
        const w = await montar();
        api.post.mockResolvedValue({ resultado: 'valido', message: 'Acceso válido.', boleto: { zona: 'Ring', fila: 'A', asiento: 5, numero_control: 'C-5' } });
        await w.find('#ev').setValue(3);
        await escanear(w);
        expect(api.post).toHaveBeenCalledWith('/api/accesos/validar', { codigo: 'TOKEN', evento_id: 3 }, { silencioso: true });
        const r = w.find('[data-testid="resultado"]');
        expect(r.attributes('data-resultado')).toBe('valido');
        expect(r.text()).toContain('Acceso válido');
        expect(r.text()).toContain('C-5');
        expect(r.classes()).toContain('bg-cta');
        expect(w.find('#cod').element.value).toBe('');
    });

    it.each([
        ['ya_utilizado', 'Ya escaneado', 409],
        ['invalido', 'Boleto inválido', 404],
        ['revocado', 'Boleto revocado', 409],
        ['otro_evento', 'Es de otro evento', 422],
        ['no_pagado', 'Compra sin pagar', 409],
    ])('%s se presenta como «%s» con texto e icono (no solo color)', async (codigo, etiqueta, status) => {
        const w = await montar();
        api.post.mockRejectedValue(rechazo(codigo, 'Detalle del servidor', status, codigo === 'invalido' ? undefined : { zona: 'Ring', fila: 'A', asiento: 1, numero_control: 'C-1' }));
        await escanear(w);
        const r = w.find('[data-testid="resultado"]');
        expect(r.attributes('data-resultado')).toBe(codigo);
        expect(r.text()).toContain(etiqueta);
        expect(r.text()).toContain('Detalle del servidor');
        expect(r.find('svg').exists()).toBe(true);
    });

    it('un fallo sin cuerpo de resultado (red) no se confunde con un boleto válido', async () => {
        const w = await montar();
        api.post.mockRejectedValue(Object.assign(new Error('Sin conexión'), { status: 0, red: true }));
        await escanear(w);
        expect(w.find('[data-testid="resultado"]').text()).toContain('No se pudo validar');
        expect(w.find('[data-testid="resultado"]').classes()).not.toContain('bg-cta');
    });

    it('mapea los códigos del backend a los 6 estados pedidos', () => {
        for (const c of ['valido', 'ya_utilizado', 'invalido', 'revocado', 'otro_evento', 'no_pagado']) expect(estadoAcceso(c).etiqueta).not.toBe('No se pudo validar');
        expect(estadoAcceso('hash_invalido').etiqueta).toBe('Boleto inválido');
    });
});
