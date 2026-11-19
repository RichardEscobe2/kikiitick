import { describe, expect, it } from 'vitest';
import { AREAS, homeParaRol, menuPara, puedeEntrarAArea } from '../navConfig';

const planos = (grupos) => grupos.flatMap((g) => g.items);

describe('navConfig', () => {
    it('el área de administración ofrece solicitudes, usuarios y bitácora', () => {
        const etiquetas = planos(menuPara('admin', 'admin')).map((i) => i.label);
        expect(etiquetas).toEqual(['Solicitudes', 'Usuarios', 'Bitácora de auditoría']);
    });

    it('el área de organizador ofrece su operación y nada de administración', () => {
        const items = planos(menuPara('organizador', 'organizador'));
        expect(items.map((i) => i.label)).toEqual(['Dashboard', 'Mis recintos', 'Eventos', 'Taquillas', 'Personal de puerta', 'Mis solicitudes']);
        expect(items.every((i) => !i.to.startsWith('/admin'))).toBe(true);
    });

    it('nunca incluye "Finanzas" ni "Configuración" (no existen módulos que los respalden)', () => {
        for (const area of Object.keys(AREAS)) {
            const etiquetas = planos(menuPara(area, area === 'admin' ? 'admin' : 'organizador')).map((i) => i.label.toLowerCase());
            expect(etiquetas.some((e) => e.includes('finanzas') || e.includes('configuraci'))).toBe(false);
        }
    });

    it('un rol sin acceso al área recibe un menú vacío', () => {
        expect(menuPara('admin', 'organizador')).toEqual([]);
        expect(menuPara('organizador', 'cliente')).toEqual([]);
        expect(menuPara('organizador', 'vendedor')).toEqual([]);
        expect(menuPara('inexistente', 'admin')).toEqual([]);
    });

    it('el admin también puede entrar al área de organizador (soporte), no al revés', () => {
        expect(puedeEntrarAArea('organizador', 'admin')).toBe(true);
        expect(puedeEntrarAArea('admin', 'organizador')).toBe(false);
        expect(puedeEntrarAArea('organizador', 'acceso')).toBe(false);
    });

    it('cada entrada tiene ruta única, ícono y etiqueta', () => {
        const todos = Object.keys(AREAS).flatMap((a) => planos(menuPara(a, 'admin')));
        expect(new Set(todos.map((i) => i.to)).size).toBe(todos.length);
        todos.forEach((i) => { expect(i.icon).toBeTruthy(); expect(i.label.length).toBeGreaterThan(2); });
    });

    it('homeParaRol lleva a cada rol a su herramienta de trabajo', () => {
        expect(homeParaRol('admin')).toBe('/admin/solicitudes');
        expect(homeParaRol('organizador')).toBe('/organizador/dashboard');
        expect(homeParaRol('vendedor')).toBe('/pos');
        expect(homeParaRol('acceso')).toBe('/puerta');
        expect(homeParaRol('cliente')).toBe('/');
        expect(homeParaRol(undefined)).toBe('/');
    });
});
