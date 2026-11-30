import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { formatFechaCorta, formatFechaHora } from '../format';
import { aCampoLocal, diaNegocio } from '../zona';

/** Una función a las 20:00 del recinto se ve igual desde cualquier navegador. */
describe('zona horaria del negocio', () => {
    const FUNCION = '2026-12-05T20:00:00-06:00';

    beforeEach(() => vi.stubEnv('TZ', 'Asia/Tokyo'));
    afterEach(() => vi.unstubAllEnvs());

    it('muestra la hora del recinto, venga con desfase o en UTC', () => {
        expect(formatFechaHora(FUNCION)).toContain('20:00 hrs');
        expect(formatFechaHora('2026-12-06T02:00:00.000000Z')).toContain('20:00 hrs');
        expect(formatFechaCorta(FUNCION).dia).toBe(5);
    });

    it('el formulario recupera la hora tecleada sin desplazarla', () => {
        expect(aCampoLocal(FUNCION)).toBe('2026-12-05T20:00');
        expect(aCampoLocal('')).toBe('');
    });

    it('el día es el del negocio aunque en UTC ya sea mañana', () => {
        expect(diaNegocio('2026-12-06T03:30:00Z')).toBe('2026-12-05');
    });
});
