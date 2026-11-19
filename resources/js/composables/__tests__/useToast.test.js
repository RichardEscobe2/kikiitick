import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useToast } from '../useToast';

describe('useToast', () => {
    beforeEach(() => { vi.useFakeTimers(); useToast().limpiar(); });
    afterEach(() => { vi.useRealTimers(); });

    it('agrega avisos con tipo, mensaje y los retira solos tras su duración', () => {
        const t = useToast();
        t.exito('Guardado');
        expect(t.toasts.value).toHaveLength(1);
        expect(t.toasts.value[0]).toMatchObject({ tipo: 'exito', mensaje: 'Guardado' });
        vi.advanceTimersByTime(4001);
        expect(t.toasts.value).toHaveLength(0);
    });

    it('los errores duran más y duracion 0 los deja fijos hasta cerrarlos', () => {
        const t = useToast();
        t.error('Falló');
        vi.advanceTimersByTime(5000);
        expect(t.toasts.value).toHaveLength(1);
        vi.advanceTimersByTime(3500);
        expect(t.toasts.value).toHaveLength(0);

        const id = t.aviso('Revisa tu cuenta', { duracion: 0 });
        vi.advanceTimersByTime(60000);
        expect(t.toasts.value).toHaveLength(1);
        t.quitar(id);
        expect(t.toasts.value).toHaveLength(0);
    });

    it('un mismo mensaje no se apila: reinicia el temporizador del existente', () => {
        const t = useToast();
        t.error('Sin conexión');
        vi.advanceTimersByTime(6000);
        t.error('Sin conexión');
        expect(t.toasts.value).toHaveLength(1);
        vi.advanceTimersByTime(6000);
        expect(t.toasts.value).toHaveLength(1);
        vi.advanceTimersByTime(2500);
        expect(t.toasts.value).toHaveLength(0);
    });

    it('muestra como máximo 4 y descarta el más antiguo', () => {
        const t = useToast();
        ['a', 'b', 'c', 'd', 'e'].forEach((m) => t.info(m));
        expect(t.toasts.value.map((x) => x.mensaje)).toEqual(['b', 'c', 'd', 'e']);
    });

    it('quitar un id inexistente no falla y limpiar() vacía y cancela temporizadores', () => {
        const t = useToast();
        expect(() => t.quitar(999)).not.toThrow();
        t.info('x');
        t.limpiar();
        expect(t.toasts.value).toHaveLength(0);
        expect(vi.getTimerCount()).toBe(0);
    });
});
