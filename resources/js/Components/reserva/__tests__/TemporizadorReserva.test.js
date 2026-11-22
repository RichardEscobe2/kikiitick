import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import TemporizadorReserva from '../TemporizadorReserva.vue';

const montar = (segundos, props = {}) => mount(TemporizadorReserva, { props: { hasta: Date.now() + segundos * 1000, ...props } });
const avanzar = async (s) => { vi.advanceTimersByTime(s * 1000); await nextTick(); };

describe('TemporizadorReserva', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('muestra MM:SS destacado y su etiqueta', () => {
        const w = montar(272);
        expect(w.find('[data-testid="digitos"]').text()).toBe('04:32');
        expect(w.text()).toContain('Tu reserva expira en');
        expect(w.find('[role="timer"]').attributes('aria-label')).toBe('Tiempo restante de tu reserva');
        expect(w.find('[role="timer"]').attributes('aria-live')).toBeUndefined();
    });

    it('cambia de fase en 121 s (normal), 120 s (ámbar) y 60 s (rojo)', async () => {
        const w = montar(121);
        const fase = () => w.find('[role="timer"]').attributes('data-fase');
        expect(fase()).toBe('normal');
        await avanzar(1);
        expect(fase()).toBe('ambar');
        expect(w.find('[role="timer"]').classes().join(' ')).toContain('amber');
        await avanzar(60);
        expect(fase()).toBe('rojo');
        expect(w.find('[role="timer"]').classes().join(' ')).toContain('danger');
    });

    it('en rojo cambia el icono (no depende solo del color) y pulsa solo con movimiento permitido', async () => {
        const w = montar(61);
        const icono = () => w.find('[role="timer"] svg');
        expect(icono().classes().join(' ')).toContain('lucide-timer');
        await avanzar(1);
        expect(icono().classes().join(' ')).toContain('lucide-alarm-clock');
        expect(icono().classes()).toContain('motion-safe:animate-pulse');
    });

    it('la barra es proporcional al tiempo restante', async () => {
        const w = montar(150, { total: 300 });
        expect(w.find('[data-testid="barra"]').attributes('style')).toContain('width: 50%');
        await avanzar(75);
        expect(w.find('[data-testid="barra"]').attributes('style')).toContain('width: 25%');
        expect(w.find('[data-testid="barra"]').classes()).toContain('motion-reduce:transition-none');
    });

    it('anuncia a lectores de pantalla solo en 5 min, 2 min, 1 min y 30 s, una vez cada uno', async () => {
        const w = montar(300);
        await nextTick();
        const anuncio = () => w.find('[data-testid="anuncio"]').text();
        expect(anuncio()).toBe('Te quedan 5 minutos para pagar.');
        await avanzar(10);
        expect(anuncio()).toBe('Te quedan 5 minutos para pagar.');   // sin cambios entre umbrales
        await avanzar(170);   // 120 s
        expect(anuncio()).toBe('Te quedan 2 minutos para pagar.');
        await avanzar(60);
        expect(anuncio()).toBe('Te quedan 1 minuto para pagar.');
        await avanzar(30);
        expect(anuncio()).toBe('Te quedan 30 segundos para pagar.');
        expect(w.find('[data-testid="anuncio"]').attributes('aria-live')).toBe('polite');
    });

    it('emite «expirado» una sola vez', async () => {
        const w = montar(3);
        await avanzar(10);
        expect(w.emitted('expirado')).toHaveLength(1);
        await avanzar(10);
        expect(w.emitted('expirado')).toHaveLength(1);
        expect(w.find('[data-testid="digitos"]').text()).toBe('00:00');
    });

    it('la variante compacta es de una línea y sin barra', () => {
        const w = montar(200, { compacto: true });
        expect(w.find('[data-testid="barra"]').exists()).toBe(false);
        expect(w.find('[role="timer"]').classes()).toContain('inline-flex');
    });
});
