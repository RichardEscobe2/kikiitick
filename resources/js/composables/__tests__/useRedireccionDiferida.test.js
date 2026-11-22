import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import { useRedireccionDiferida } from '../useRedireccionDiferida';

const montar = (segundos, alTerminar) => {
    let api;
    const w = mount(defineComponent({ setup() { api = useRedireccionDiferida(segundos, alTerminar); return () => null; } }));

    return { w, api };
};

describe('useRedireccionDiferida', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('no cuenta hasta llamar a iniciar() y luego baja cada segundo', () => {
        const fin = vi.fn();
        const { api } = montar(3, fin);
        vi.advanceTimersByTime(5000);
        expect(api.restante.value).toBe(3);
        expect(api.activa.value).toBe(false);

        api.iniciar();
        expect(api.activa.value).toBe(true);
        vi.advanceTimersByTime(1000);
        expect(api.restante.value).toBe(2);
        expect(api.progreso.value).toBe(33);
        expect(fin).not.toHaveBeenCalled();
    });

    it('al terminar los 3 s redirige una sola vez', () => {
        const fin = vi.fn();
        const { api } = montar(3, fin);
        api.iniciar();
        vi.advanceTimersByTime(10000);
        expect(fin).toHaveBeenCalledTimes(1);
        expect(api.activa.value).toBe(false);
    });

    it('irYa() redirige de inmediato y no vuelve a hacerlo al agotarse el tiempo', () => {
        const fin = vi.fn();
        const { api } = montar(3, fin);
        api.iniciar();
        vi.advanceTimersByTime(1000);
        api.irYa();
        expect(fin).toHaveBeenCalledTimes(1);
        vi.advanceTimersByTime(10000);
        expect(fin).toHaveBeenCalledTimes(1);
    });

    it('un segundo iniciar() no duplica el intervalo', () => {
        const fin = vi.fn();
        const { api } = montar(3, fin);
        api.iniciar();
        api.iniciar();
        vi.advanceTimersByTime(1000);
        expect(api.restante.value).toBe(2);
    });

    it('al desmontar limpia el intervalo y no redirige', () => {
        const fin = vi.fn();
        const { w, api } = montar(3, fin);
        api.iniciar();
        w.unmount();
        vi.advanceTimersByTime(10000);
        expect(fin).not.toHaveBeenCalled();
    });
});
