import { describe, expect, it } from 'vitest';
import { formatMxn, formatBytes } from '../format';

describe('formatMxn', () => {
    it('formatea pesos mexicanos con separador de miles y dos decimales', () => {
        expect(formatMxn(1234.5)).toBe('$1,234.50');
        expect(formatMxn(48000)).toBe('$48,000.00');
        expect(formatMxn('2677.5')).toBe('$2,677.50');
        expect(formatMxn(0)).toBe('$0.00');
    });

    it('puede omitir centavos y soporta negativos', () => {
        expect(formatMxn(1500, { sinCentavos: true })).toBe('$1,500');
        expect(formatMxn(-21400)).toBe('-$21,400.00');
    });

    it('valores vacíos o no numéricos se muestran como guion, nunca como NaN', () => {
        for (const v of [null, undefined, '', 'abc', NaN]) expect(formatMxn(v)).toBe('—');
    });
});

describe('formatBytes', () => {
    it('elige la unidad legible', () => {
        expect(formatBytes(512)).toBe('512 B');
        expect(formatBytes(1800000)).toBe('1.7 MB');
        expect(formatBytes(2400)).toBe('2.3 KB');
        expect(formatBytes(null)).toBe('');
    });
});

describe('fechas de evento', () => {
    it('formatFechaHora da «Día D mes · HH:MM hrs» y vacío si la fecha no es válida', async () => {
        const { formatFechaHora } = await import('../format');
        expect(formatFechaHora('2030-12-12T20:00:00')).toMatch(/^[A-ZÁÉÍÓÚ][a-záéíóú]+ 12 dic · 20:00 hrs$/);
        expect(formatFechaHora('no-es-fecha')).toBe('');
        expect(formatFechaHora(null)).toBe('');
    });

    it('formatFechaCorta devuelve mes abreviado sin punto y día', async () => {
        const { formatFechaCorta } = await import('../format');
        expect(formatFechaCorta('2030-11-14T21:00:00')).toEqual({ mes: 'nov', dia: 14 });
        expect(formatFechaCorta('x')).toBeNull();
    });

    it('horaApertura resta los minutos al inicio', async () => {
        const { horaApertura } = await import('../format');
        expect(horaApertura('2030-12-12T20:00:00', 90)).toBe('18:30');
        expect(horaApertura('2030-12-12T20:00:00', 0)).toBe('20:00');
        expect(horaApertura('2030-12-12T20:00:00', null)).toBeNull();
        expect(horaApertura(null, 30)).toBeNull();
    });

    it('formatDuracion combina horas y minutos', async () => {
        const { formatDuracion } = await import('../format');
        expect([140, 90, 180, 0, null].map(formatDuracion)).toEqual(['2 h 20 min', '1 h 30 min', '3 h', '', '']);
    });
});
