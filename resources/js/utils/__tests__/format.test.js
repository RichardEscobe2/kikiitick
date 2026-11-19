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
