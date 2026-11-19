import { describe, expect, it } from 'vitest';
import { colorTexto, contraste } from '../color';

describe('colorTexto / contraste', () => {
    it('elige blanco sobre fondos oscuros y casi negro sobre claros', () => {
        expect(colorTexto('#4F46E5')).toBe('#ffffff');
        expect(colorTexto('#006C4A')).toBe('#ffffff');
        expect(colorTexto('#FEF3C7')).toBe('#111827');
        expect(colorTexto('#F59E0B')).toBe('#111827');
        expect(colorTexto('#A855F7')).toBe('#000000');   // ni blanco ni casi negro llegan a 4.5:1
    });

    it('siempre alcanza al menos 4.5:1 con la combinación elegida (colores típicos de zona)', () => {
        for (const bg of ['#4F46E5', '#059669', '#F59E0B', '#EF4444', '#0EA5E9', '#A855F7', '#10B981', '#F97316', '#FACC15', '#64748B']) {
            expect(contraste(colorTexto(bg), bg), bg).toBeGreaterThanOrEqual(4.5);
        }
    });

    it('acepta #rgb y nulos sin romper', () => {
        expect(colorTexto('#fff')).toBe('#111827');
        expect(colorTexto('#000')).toBe('#ffffff');
        expect(colorTexto(null)).toBe('#ffffff');
        expect(colorTexto('no-es-color')).toBe('#ffffff');
    });
});
