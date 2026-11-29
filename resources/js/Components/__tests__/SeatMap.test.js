import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import SeatMap from '../SeatMap.vue';

const zonas = [{ id: 1, nombre_zona: 'Ring VIP', precio_base: 3200, color_bg: '#4F46E5' }, { id: 2, nombre_zona: 'General', precio_base: 850, color_bg: '#FACC15' }];
const asientos = [
    { id: 10, fila: 'A', numero: 1, estatus: 'disponible', zona_evento_id: 1, precio_base: 3200, tipo: 'asiento' },
    { id: 11, fila: 'A', numero: 2, estatus: 'reservado', zona_evento_id: 1, precio_base: 3200, tipo: 'asiento' },
    { id: 12, fila: 'A', numero: 3, estatus: 'vendido', zona_evento_id: 1, precio_base: 3200, tipo: 'asiento' },
    { id: 13, fila: 'B', numero: 1, estatus: 'disponible', zona_evento_id: 2, precio_base: 850, tipo: 'asiento' },
    { id: 14, fila: '~1', numero: 0, tipo: 'escenario', estatus: 'bloqueado' },
    { id: 15, fila: 'B', numero: 2, tipo: 'pasillo', es_pasillo: true, estatus: 'bloqueado' },
];
const montar = (props = {}) => mount(SeatMap, { props: { asientos, zonas, ...props } });
const boton = (w, id) => w.findAll('button[aria-pressed]').find((b) => b.attributes('aria-label').includes(`Asiento ${id}`));

describe('SeatMap', () => {
    it('cada butaca es un botón con nombre accesible: fila, asiento, zona, precio y estado', () => {
        const w = montar();
        const labels = w.findAll('button[aria-pressed]').map((b) => b.attributes('aria-label'));
        expect(labels[0]).toBe('Fila A · Asiento 1 · Ring VIP · $3200.00 MXN');
        expect(labels[1]).toContain('(reservado)');
        expect(labels[2]).toContain('(vendido)');
    });

    it('solo las butacas disponibles se pueden elegir; reservadas y vendidas quedan deshabilitadas', () => {
        const w = montar();
        const btns = w.findAll('button[aria-pressed]');
        expect(btns.map((b) => b.attributes('disabled') !== undefined)).toEqual([false, true, true, false]);
    });

    it('el estado no depende solo del color: vendido lleva ✕ y los demás su número', () => {
        const w = montar();
        const btns = w.findAll('button[aria-pressed]');
        expect(btns[2].text()).toBe('✕');
        expect(btns[0].text()).toBe('1');
    });

    it('elegir una butaca emite toggle con ella; una no disponible no emite', async () => {
        const w = montar();
        const btns = w.findAll('button[aria-pressed]');
        await btns[0].trigger('click');
        await btns[1].trigger('click');
        expect(w.emitted('toggle')).toHaveLength(1);
        expect(w.emitted('toggle')[0][0].id).toBe(10);
    });

    it('la butaca seleccionada se anuncia como presionada y se puede quitar', async () => {
        const w = montar({ seleccionados: [10] });
        const b = w.findAll('button[aria-pressed]')[0];
        expect(b.attributes('aria-pressed')).toBe('true');
        await b.trigger('click');
        expect(w.emitted('toggle')).toHaveLength(1);
    });

    it('bloqueado (reservando) impide elegir cualquier butaca', async () => {
        const w = montar({ bloqueado: true });
        expect(w.findAll('button[aria-pressed]').every((b) => b.attributes('disabled') !== undefined)).toBe(true);
    });

    it('el texto sobre el color de cada zona siempre es legible', () => {
        const w = montar();
        const [vip, general] = [w.findAll('button[aria-pressed]')[0], w.findAll('button[aria-pressed]')[3]];
        expect(vip.attributes('style')).toMatch(/color:\s*(#ffffff|rgb\(255, 255, 255\))/i);
        expect(general.attributes('style')).toMatch(/color:\s*(#111827|rgb\(17, 24, 39\))/i);
    });

    it('dibuja el escenario y el pasillo del plano (sirve para frontal y Arena 360°) sin rotular filas internas', () => {
        const w = montar();
        expect(w.find('[title="Escenario"]').exists()).toBe(true);
        expect(w.text()).not.toContain('~1');
        expect(w.findAll('button[aria-pressed]')).toHaveLength(4);
    });

    it('la leyenda enumera estados y zonas con su tarifa', () => {
        const t = montar().text();
        for (const s of ['Seleccionado', 'En reserva', 'Ocupado', 'Ring VIP', '$3200.00', 'General']) expect(t).toContain(s);
    });

    it('los controles de zoom tienen nombre y cambian el porcentaje', async () => {
        const w = montar();
        await nextTick(); // el ajuste inicial del plano al ancho corre tras montar
        const antes = w.text().match(/(\d+)%/)[1];
        await w.find('[aria-label="Acercar"]').trigger('click');
        expect(w.text().match(/(\d+)%/)[1]).not.toBe(antes);
        expect(w.find('[aria-label="Alejar"]').exists()).toBe(true);
    });
});

describe('SeatMap · escenario arquitectónico', () => {
    const celda = (id, fila, tipo, numero = 0) => ({ id, fila, numero, tipo, estatus: tipo === 'asiento' ? 'disponible' : 'bloqueado', zona_evento_id: 1, precio_base: 100, es_pasillo: tipo !== 'asiento' && tipo !== 'escenario' });
    const frontal = [celda(1, '~0', 'vacio'), celda(2, '~0', 'escenario'), celda(3, '~0', 'escenario'), celda(4, '~0', 'vacio'),
        celda(5, '~1', 'escenario'), celda(6, '~1', 'escenario'), ...[1, 2, 3, 4].map((n) => celda(10 + n, 'A', 'asiento', n))];

    it('frontal: una sola franja delgada «Escenario», sin celdas con forma de butaca ni «ESC»', () => {
        const w = montar({ asientos: frontal });
        const franjas = w.findAll('[data-testid="franja-escenario"]');
        expect(franjas).toHaveLength(1);
        expect(franjas[0].classes()).toEqual(expect.arrayContaining(['tracking-widest', 'uppercase']));
        expect(franjas[0].attributes('style')).toContain('height: 14px');
        expect(franjas[0].attributes('style')).toContain('font-size: 8px');
        expect(franjas[0].text()).toBe('Escenario');
        expect(franjas[0].attributes('style')).toContain('width: 70px');
        expect(w.text()).not.toMatch(/\bESC\b/);
        expect(w.findAll('button[aria-pressed]')).toHaveLength(4);
        expect(w.findAll('[data-fila-escenario] .h-8')).toHaveLength(0);
    });

    it('arena 360°: un bloque central continuo con una sola etiqueta y las butacas alrededor', () => {
        const arena = ['A', 'B', 'C', 'D', 'E'].flatMap((f, i) => [1, 2, 3, 4].map((n) => celda(i * 10 + n, f, i > 0 && i < 4 && (n === 2 || n === 3) ? 'escenario' : 'asiento', n)));
        const w = montar({ asientos: arena });
        const bloques = w.findAll('[data-testid="bloque-escenario"]');
        expect(bloques).toHaveLength(3);
        expect(bloques.map((b) => b.text())).toEqual(['', 'Escenario', '']);
        expect(bloques[0].classes()).toContain('rounded-t-xl');
        expect(bloques[2].classes()).toContain('rounded-b-xl');
        expect(w.find('[data-testid="franja-escenario"]').exists()).toBe(false);
        expect(w.findAll('button[aria-pressed]')).toHaveLength(14);
    });

    it('sin escenario en el plano dibuja la misma franja arriba', () => {
        const w = montar({ asientos: [celda(1, 'A', 'asiento', 1)] });
        expect(w.find('[data-testid="franja-escenario"]').attributes('style')).toContain('height: 14px');
    });

    it.each([[true, 358, 38, 30], [false, 358, 50, 50]])('encuadre inicial (móvil=%s): ajusta al ancho y «−» respeta el mínimo', async (movil, ancho, esperado, minimo) => {
        if (movil) window.matchMedia = vi.fn(() => ({ matches: true }));
        const anchos = vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockReturnValue(ancho);
        const contenido = vi.spyOn(HTMLElement.prototype, 'scrollWidth', 'get').mockReturnValue(900);
        const w = montar();
        await nextTick(); await nextTick();
        expect(w.text()).toContain(`${esperado}%`);
        // El rótulo compensa la escala: en pantalla conserva unos 7 px.
        const letra = parseFloat(w.find('[data-testid="franja-escenario"]').element.style.fontSize);
        expect((letra * esperado) / 100).toBeGreaterThanOrEqual(6.8);
        for (let i = 0; i < 6; i++) await w.find('[aria-label="Alejar"]').trigger('click');
        expect(w.text()).toContain(`${minimo}%`);
        anchos.mockRestore(); contenido.mockRestore(); delete window.matchMedia;
    });
});

