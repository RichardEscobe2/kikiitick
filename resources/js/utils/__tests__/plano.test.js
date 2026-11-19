import { describe, expect, it } from 'vitest';
import { celdaEn, contarCeldas, generarPlano, validarPlano } from '../plano';

describe('generarPlano (mismo resultado que LayoutGeneratorService del backend)', () => {
    it('frontal 5×10: una fila de escenario arriba y 50 asientos debajo', () => {
        const p = generarPlano({ tipo: 'frontal', filas: 5, asientosPorFila: 10 });
        expect([p.filas, p.columnas, p.tipo_escenario]).toEqual([6, 10, 'frontal']);
        expect(p.celdas).toHaveLength(60);
        expect(contarCeldas(p.celdas).asiento).toBe(50);
        expect(celdaEn(p, 0, 2).tipo).toBe('escenario');
        expect(celdaEn(p, 0, 7).tipo).toBe('escenario');
        expect(celdaEn(p, 0, 0).tipo).toBe('vacio');
        expect(celdaEn(p, 0, 9).tipo).toBe('vacio');
        expect(celdaEn(p, 1, 0).tipo).toBe('asiento');
    });

    it('los pasillos son columnas completas con posición 1-based', () => {
        const p = generarPlano({ tipo: 'frontal', filas: 3, asientosPorFila: 8, pasillos: [3, 6] });
        expect(p.columnas).toBe(10);
        for (const f of [1, 2, 3]) {
            expect(celdaEn(p, f, 2).tipo).toBe('pasillo');
            expect(celdaEn(p, f, 5).tipo).toBe('pasillo');
        }
        expect(contarCeldas(p.celdas).asiento).toBe(24);
    });

    it('arena 360°: escenario central de un tercio del ancho y alto, asientos alrededor', () => {
        const p = generarPlano({ tipo: 'centro', filas: 9, asientosPorFila: 9 });
        expect([p.filas, p.columnas]).toEqual([9, 9]);
        const t = contarCeldas(p.celdas);
        expect(t.escenario).toBe(9);          // 3×3
        expect(t.asiento).toBe(72);
        expect(celdaEn(p, 4, 4).tipo).toBe('escenario');
        expect(celdaEn(p, 0, 0).tipo).toBe('asiento');
    });

    it('rechaza lo mismo que el backend: arena menor a 3×3, columnas > 40, pasillo fuera de rango, tipo desconocido', () => {
        expect(() => generarPlano({ tipo: 'centro', filas: 2, asientosPorFila: 9 })).toThrow(/al menos 3 filas/);
        expect(() => generarPlano({ tipo: 'frontal', filas: 5, asientosPorFila: 39, pasillos: [1, 2] })).toThrow(/más de 40 columnas/);
        expect(() => generarPlano({ tipo: 'frontal', filas: 5, asientosPorFila: 10, pasillos: [20] })).toThrow(/fuera del plano/);
        expect(() => generarPlano({ tipo: 'frontal', filas: 27, asientosPorFila: 10 })).toThrow(/entre 1 y 26/);
        expect(() => generarPlano({ tipo: 'redondo', filas: 5, asientosPorFila: 10 })).toThrow(/no soportado/);
        expect(() => generarPlano({ tipo: 'frontal', filas: 5, asientosPorFila: 0 })).toThrow(/al menos 1 asiento/);
    });
});

describe('validarPlano (reglas de LayoutRecintoService::validar)', () => {
    const base = () => generarPlano({ tipo: 'frontal', filas: 3, asientosPorFila: 4 });

    it('un plano generado y con aforo suficiente es válido', () => {
        const p = base();
        expect(validarPlano({ ...p, capacidad: 12 })).toEqual([]);
    });

    it('exige escenario, al menos un asiento y que no supere el aforo declarado', () => {
        const p = base();
        const sinEscenario = p.celdas.map((c) => (c.tipo === 'escenario' ? { ...c, tipo: 'vacio' } : c));
        expect(validarPlano({ ...p, celdas: sinEscenario, capacidad: 99 })).toContain('Debes pintar al menos una celda de escenario.');
        const sinAsientos = p.celdas.map((c) => (c.tipo === 'asiento' ? { ...c, tipo: 'vacio' } : c));
        expect(validarPlano({ ...p, celdas: sinAsientos, capacidad: 99 })).toContain('Debes pintar al menos un asiento.');
        expect(validarPlano({ ...p, capacidad: 10 })[0]).toMatch(/12 asientos y supera el aforo máximo del recinto \(10\)/);
    });

    it('exige una celda por posición, sin faltantes ni duplicadas', () => {
        const p = base();
        expect(validarPlano({ ...p, celdas: p.celdas.slice(1), capacidad: 99 })[0]).toMatch(/exactamente una celda por posición/);
        expect(validarPlano({ ...p, celdas: [...p.celdas.slice(1), p.celdas[1]], capacidad: 99 })[0]).toMatch(/exactamente una celda por posición/);
    });

    it('máximo 26 filas con asientos (A–Z)', () => {
        const celdas = [];
        for (let f = 0; f < 28; f++) celdas.push({ fila: f, columna: 0, tipo: f === 0 ? 'escenario' : 'asiento' });
        expect(validarPlano({ filas: 28, columnas: 1, celdas, capacidad: 99 }).join(' ')).toMatch(/hasta 26 filas/);
    });
});
