import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, reactive } from 'vue';
import { nuevoRecinto } from '../useSolicitudWizard';
import { usePlanoRecinto } from '../usePlanoRecinto';
import { contarCeldas } from '../../utils/plano';

const crear = (extra = {}) => {
    const recinto = reactive({ ...nuevoRecinto(), tipo: 'frontal', capacidad_declarada: 100, ...extra });
    const scope = effectScope();
    const p = scope.run(() => usePlanoRecinto(recinto));

    return { recinto, p, scope };
};
const esperar = async () => { await nextTick(); vi.advanceTimersByTime(300); await nextTick(); };

describe('usePlanoRecinto', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('cambiar filas o asientos por fila redibuja el plano solo, sin pulsar nada', async () => {
        const { recinto, p } = crear();
        p.regenerar();
        expect(p.asientos.value).toBe(200);   // 10 × 20
        recinto.filas = 5;
        recinto.asientosPorFila = 10;
        await nextTick();
        expect(p.asientos.value).toBe(200);   // todavía dentro del debounce
        await esperar();
        expect(p.asientos.value).toBe(50);
        expect(recinto.plano.filas).toBe(6);  // 5 de asientos + la fila del escenario
    });

    it('agrupa varios cambios seguidos en un solo redibujado (debounce)', async () => {
        const { recinto, p } = crear();
        p.regenerar();
        for (const n of [2, 3, 4, 6]) { recinto.filas = n; await nextTick(); vi.advanceTimersByTime(100); }
        await esperar();
        expect(recinto.plano.filas).toBe(7);
    });

    it('parámetros vacíos, 0 o fuera de rango no lanzan ni vacían el plano', async () => {
        const { recinto, p } = crear();
        p.regenerar();
        const antes = recinto.plano;
        for (const v of ['', 0, -3]) { recinto.filas = v; await esperar(); }
        expect(recinto.plano).toBe(antes);

        recinto.filas = 5;
        recinto.asientosPorFila = 41;
        await esperar();
        expect(p.errorParametros.value).toMatch(/más de 40 columnas/);
        expect(recinto.plano).toBe(antes);   // el plano previo se conserva

        recinto.asientosPorFila = 10;
        await esperar();
        expect(p.errorParametros.value).toBe('');
        expect(p.asientos.value).toBe(50);
    });

    it('arena 360° con menos de 3 filas muestra el error en línea', async () => {
        const { recinto, p } = crear();
        p.regenerar();
        recinto.tipo = 'centro';
        recinto.filas = 2;
        await esperar();
        expect(p.errorParametros.value).toMatch(/al menos 3 filas/);
    });

    it('arena 360° y frontal cuentan bien (el escenario central consume asientos)', async () => {
        const { recinto, p } = crear();
        recinto.filas = 9; recinto.asientosPorFila = 9;
        p.regenerar();
        expect(p.asientos.value).toBe(81);
        recinto.tipo = 'centro';
        await esperar();
        expect(p.asientos.value).toBe(81 - 9);   // escenario 3×3
        expect(contarCeldas(recinto.plano.celdas).escenario).toBe(9);
    });

    it('con ediciones manuales NO regenera en silencio: pide confirmar y no pierde celdas', async () => {
        const { recinto, p } = crear();
        p.regenerar();
        recinto.plano.celdas[30].tipo = 'vacio';
        p.marcarEditado();
        recinto.filas = 4;
        await esperar();
        expect(p.pendienteRegenerar.value).toBe(true);
        expect(recinto.plano.celdas[30].tipo).toBe('vacio');
        expect(p.asientos.value).toBe(199);

        p.mantenerPlano();
        expect(p.pendienteRegenerar.value).toBe(false);
        expect(recinto.plano.celdas[30].tipo).toBe('vacio');

        recinto.filas = 3;
        await esperar();
        expect(p.pendienteRegenerar.value).toBe(true);
        p.regenerar();
        expect(p.pendienteRegenerar.value).toBe(false);
        expect(recinto.editadoAMano).toBe(false);
        expect(p.asientos.value).toBe(60);
    });

    it('contador en vivo: neutro, aviso al 90 % y exceso', async () => {
        const { recinto, p } = crear({ capacidad_declarada: 200 });
        recinto.filas = 10; recinto.asientosPorFila = 10;
        p.regenerar();
        expect(p.nivel.value).toBe('neutro');
        recinto.capacidad_declarada = 105;
        expect(p.nivel.value).toBe('aviso');
        recinto.capacidad_declarada = 60;
        expect(p.nivel.value).toBe('exceso');
        expect(p.excede.value).toBe(true);
        expect(p.sobrantes.value).toBe(40);
    });

    it('«Ajustar al aforo» deja asientos == aforo conservando filas, columnas y aforo declarado', async () => {
        const { recinto, p } = crear({ capacidad_declarada: 150 });
        p.regenerar();   // 200 asientos
        expect(p.excede.value).toBe(true);
        const dims = [recinto.plano.filas, recinto.plano.columnas, recinto.filas, recinto.asientosPorFila];
        p.ajustarAlAforo();
        expect(p.asientos.value).toBe(150);
        expect(p.excede.value).toBe(false);
        expect([recinto.plano.filas, recinto.plano.columnas, recinto.filas, recinto.asientosPorFila]).toEqual(dims);
        expect(Number(recinto.capacidad_declarada)).toBe(150);
    });

    it('sugiere dimensiones al capturar el aforo y dibuja el plano inicial; no pisa dimensiones propias', async () => {
        const { recinto, p } = crear({ capacidad_declarada: 100 });
        p.sugerirParaAforo();
        expect(recinto.filas).toBe(5);
        expect(recinto.asientosPorFila).toBe(20);
        expect(p.asientos.value).toBe(100);

        recinto.capacidad_declarada = 50;
        recinto.dimensionesTocadas = true;
        p.sugerirParaAforo();
        expect(recinto.filas).toBe(5);   // el usuario fijó sus dimensiones
    });

    it('un aforo no válido no sugiere nada', () => {
        const { recinto, p } = crear({ capacidad_declarada: '' });
        p.sugerirParaAforo();
        expect(recinto.plano).toBeNull();
        expect(p.aforo.value).toBe(0);
    });

    it('al cerrar el alcance cancela el temporizador pendiente', async () => {
        const { recinto, p, scope } = crear();
        p.regenerar();
        recinto.filas = 3;
        await nextTick();
        scope.stop();
        vi.advanceTimersByTime(1000);
        expect(p.asientos.value).toBe(200);
    });
});
