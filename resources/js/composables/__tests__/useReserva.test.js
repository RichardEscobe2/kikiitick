import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useReserva } from '../useReserva';

const api = { get: vi.fn() };
const DATA = { evento_id: 7, evento_titulo: 'Torneo Estelar', asientos: [{ id: 1, etiqueta: 'A1', nombre_zona: 'Ring', precio_base: 300, comision: 12 }], expira_en: '2030-01-01T00:00:00Z', segundos_restantes: 240 };

describe('useReserva', () => {
    beforeEach(() => { api.get.mockReset(); sessionStorage.clear(); useReserva().limpiar(); });

    it('sincronizar hidrata la reserva con los segundos restantes del servidor', async () => {
        api.get.mockResolvedValue({ data: DATA });
        const { reserva, sincronizar, vigente, vigentePara } = useReserva();
        await sincronizar(api);
        expect(api.get).toHaveBeenCalledWith('/api/boletos/reserva-activa', { silencioso: true });
        expect(reserva.eventoId).toBe(7);
        expect(reserva.eventoTitulo).toBe('Torneo Estelar');
        expect(reserva.asientos).toHaveLength(1);
        expect(reserva.expiraEn - Date.now()).toBeGreaterThan(238_000);
        expect(reserva.expiraEn - Date.now()).toBeLessThanOrEqual(240_000);
        expect(vigente.value).toBe(true);
        expect(vigentePara(7)).toBe(true);
        expect(vigentePara(8)).toBe(false);
        expect(JSON.parse(sessionStorage.getItem('kikiitick_reserva_activa')).eventoId).toBe(7);
    });

    it('con data null limpia una reserva que ya no existe en el servidor (y la caché)', async () => {
        const r = useReserva();
        r.iniciar(7, [{ id: 1 }], 'X');
        expect(r.vigente.value).toBe(true);
        api.get.mockResolvedValue({ data: null });
        await r.sincronizar(api);
        expect(r.vigente.value).toBe(false);
        expect(r.reserva.asientos).toHaveLength(0);
        expect(sessionStorage.getItem('kikiitick_reserva_activa')).toBeNull();
    });

    it('si la red falla conserva lo que había (el servidor decide al pagar)', async () => {
        const r = useReserva();
        r.iniciar(7, [{ id: 1 }], 'X');
        api.get.mockRejectedValue(new Error('red'));
        await expect(r.sincronizar(api)).resolves.toBeNull();
        expect(r.vigente.value).toBe(true);
    });

    it('iniciar guarda el título del evento y un plazo de 5 minutos; limpiar lo borra todo', () => {
        const r = useReserva();
        r.iniciar('7', [{ id: 1 }, { id: 2 }], 'Torneo');
        expect(r.reserva).toMatchObject({ eventoId: 7, eventoTitulo: 'Torneo' });
        expect(r.segundosRestantes()).toBeGreaterThan(295);
        r.limpiar();
        expect(r.reserva).toMatchObject({ eventoId: null, eventoTitulo: '', expiraEn: 0 });
        expect(r.segundosRestantes()).toBe(0);
    });

    it('un único temporizador limpia la reserva cuando vence', () => {
        vi.useFakeTimers();
        try {
            const r = useReserva();
            r.iniciar(7, [{ id: 1 }], 'X');
            vi.advanceTimersByTime(299_000);
            expect(r.vigente.value).toBe(true);
            vi.advanceTimersByTime(2_000);
            expect(r.vigente.value).toBe(false);
            expect(r.reserva.eventoId).toBeNull();
        } finally {
            vi.useRealTimers();
        }
    });
});
