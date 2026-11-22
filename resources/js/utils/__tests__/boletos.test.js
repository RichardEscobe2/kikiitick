import { describe, expect, it } from 'vitest';
import { clasificarOrdenes, resumenBoletos } from '../boletos';

const AHORA = new Date('2030-06-15T12:00:00Z').getTime();
const o = (id, estatus_pago, fecha, boletos = []) => ({ id, estatus_pago, evento: { titulo: `E${id}`, fecha_hora: fecha }, boletos });

describe('clasificarOrdenes', () => {
    it('separa pendientes, próximas (más cercana primero) y pasadas (más reciente primero)', () => {
        const g = clasificarOrdenes([
            o(1, 'pagado', '2030-07-01T20:00:00Z'), o(2, 'pagado', '2030-06-20T20:00:00Z'), o(3, 'pagado', '2030-05-01T20:00:00Z'),
            o(4, 'pagado', '2030-06-01T20:00:00Z'), o(5, 'pendiente', '2030-06-30T20:00:00Z'),
        ], AHORA);
        expect(g.proximas.map((x) => x.id)).toEqual([2, 1]);
        expect(g.pasadas.map((x) => x.id)).toEqual([4, 3]);
        expect(g.pendientes.map((x) => x.id)).toEqual([5]);
    });

    it('un evento que empezó hace menos de 6 h sigue contando como próximo', () => {
        expect(clasificarOrdenes([o(1, 'pagado', '2030-06-15T08:00:00Z')], AHORA).proximas).toHaveLength(1);
        expect(clasificarOrdenes([o(1, 'pagado', '2030-06-15T05:00:00Z')], AHORA).pasadas).toHaveLength(1);
    });
});

describe('resumenBoletos', () => {
    it('cuenta solo boletos vigentes (no usados ni revocados) y devuelve el próximo evento', () => {
        const proximas = [o(1, 'pagado', 'x', [{ estatus: 'pendiente' }, { estatus: 'validado' }]), o(2, 'pagado', 'y', [{ estatus: 'pendiente' }, { estatus: 'revocado' }])];
        const r = resumenBoletos(proximas);
        expect(r.activos).toBe(2);
        expect(r.proximo.titulo).toBe('E1');
    });
    it('sin próximas: cero y sin evento', () => expect(resumenBoletos([])).toEqual({ activos: 0, proximo: null }));
});
