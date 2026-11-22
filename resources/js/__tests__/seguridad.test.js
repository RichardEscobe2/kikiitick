import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

/** OWASP A03 · el cliente nunca pinta HTML generado por usuarios: ni `v-html`, ni `innerHTML`, ni `eval`. */
const raiz = join(__dirname, '..');
const archivos = (dir) => readdirSync(dir).flatMap((n) => {
    const ruta = join(dir, n);
    if (statSync(ruta).isDirectory()) return n === '__tests__' ? [] : archivos(ruta);

    return /\.(vue|js)$/.test(n) ? [ruta] : [];
});
const fuentes = archivos(raiz).map((r) => [r.replace(raiz, ''), readFileSync(r, 'utf8')]);

describe('Seguridad del cliente (XSS)', () => {
    it('no existe ningún v-html en las vistas ni componentes', () => {
        expect(fuentes.filter(([, s]) => /v-html/.test(s)).map(([r]) => r)).toEqual([]);
    });

    it('no se asigna innerHTML/outerHTML ni se usa eval o new Function', () => {
        const malos = fuentes.filter(([, s]) => /\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|\beval\(|new Function\(/.test(s)).map(([r]) => r);
        expect(malos).toEqual([]);
    });

    it('los enlaces que abren pestaña nueva llevan rel="noopener"', () => {
        const sinRel = fuentes.filter(([, s]) => /target="_blank"/.test(s) && !/rel="noopener/.test(s)).map(([r]) => r);
        expect(sinRel).toEqual([]);
    });
});
