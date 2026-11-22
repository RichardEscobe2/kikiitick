import { describe, expect, it } from 'vitest';
import { bancoPorClabe, esClabeValida, formatearClabe, soloDigitos } from '../clabe';

describe('clabe', () => {
    it('valida longitud y dígito verificador (mismos casos que ClabeInterbancariaTest del servidor)', () => {
        expect(esClabeValida('002010077777777771')).toBe(true);   // ejemplo oficial de Banxico
        expect(esClabeValida('012180001234567899')).toBe(true);
        expect(esClabeValida('0121 8000 1234 5678 99')).toBe(true);
        for (const mala of ['', '00201007777777777', '0020100777777777712', '00201007777777777A', '002010077777777772', '012180001234567891']) {
            expect(esClabeValida(mala), mala).toBe(false);
        }
    });

    it('agrupa en banco · plaza · cuenta · verificador y solo admite dígitos', () => {
        expect(formatearClabe('012180001234567899')).toBe('012 180 00123456789 9');
        expect(formatearClabe('012180')).toBe('012 180');
        expect(formatearClabe('01a2-18')).toBe('012 18');
        expect(soloDigitos('012 180 00123456789 9 extra 77')).toBe('012180001234567899');
    });

    it('sugiere el banco por los 3 primeros dígitos', () => {
        const bancos = [{ clave: '012', descripcion: 'BBVA México' }, { clave: '072', descripcion: 'Banorte' }];
        expect(bancoPorClabe('0121', bancos)).toBe('BBVA México');
        expect(bancoPorClabe('072', bancos)).toBe('Banorte');
        expect(bancoPorClabe('99', bancos)).toBe('');
        expect(bancoPorClabe('999', bancos)).toBe('');
    });
});
