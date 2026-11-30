import { describe, expect, it } from 'vitest';
import { PATRON_CORREO, requisitosContrasena } from '../useSaneoFormulario';

describe('PATRON_CORREO (RN-24)', () => {
    // Mismos casos que tests/Feature/RegistroCorreoTest.php: si una capa cambia, la otra debe cambiar con ella.
    it.each(['arturo@gmail', 'a@localhost', 'a@x.c', 'a b@x.com', 'arturo.gmail.com', 'arturo@', 'a@gmail.'])('rechaza %s', (correo) => {
        expect(PATRON_CORREO.test(correo)).toBe(false);
    });

    it.each(['a@gmail.com', 'A@Mi-Dominio.MX', 'nombre.apellido@empresa.com.mx'])('acepta %s', (correo) => {
        expect(PATRON_CORREO.test(correo)).toBe(true);
    });
});

describe('requisitosContrasena', () => {
    const cumplidos = (c) => requisitosContrasena(c).filter((r) => r.cumplido).map((r) => r.clave);

    it('una contraseña completa cumple los 5 requisitos', () => {
        expect(cumplidos('Fixture#Formulario1')).toEqual(['longitud', 'mayuscula', 'minuscula', 'numero', 'especial']);
    });

    it.each([['Ab#1', ['mayuscula', 'minuscula', 'numero', 'especial']], ['fixture#formulario1', ['longitud', 'minuscula', 'numero', 'especial']], ['FixtureFormulario1', ['longitud', 'mayuscula', 'minuscula', 'numero']]])('%s', (clave, esperados) => {
        expect(cumplidos(clave)).toEqual(esperados);
    });

    it('guion bajo y guion cuentan como símbolo, igual que Password::symbols() del servidor', () => {
        expect(cumplidos('Abcdefg1_')).toContain('especial');
        expect(cumplidos('Abcdefg1-')).toContain('especial');
    });
});
