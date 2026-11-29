import { describe, expect, it } from 'vitest';
import { AREAS, MENU_CUENTA, accesosPerfilPara, homeParaRol, menuCuentaPara, puedeEntrarAArea, seccionesPara } from '../navConfig';

describe('navConfig', () => {
    it('el área de administración ofrece solicitudes, usuarios y bitácora', () => {
        const etiquetas = seccionesPara('admin', 'admin').map((i) => i.label);
        expect(etiquetas).toEqual(['Solicitudes', 'Usuarios', 'Bitácora de auditoría']);
    });

    it('el área de organizador ofrece su operación y nada de administración', () => {
        const items = seccionesPara('organizador', 'organizador');
        expect(items.map((i) => i.label)).toEqual(['Dashboard', 'Mis recintos', 'Eventos', 'Taquillas', 'Corte de caja', 'Personal de puerta', 'Mis solicitudes']);
        expect(items.every((i) => !i.to.startsWith('/admin'))).toBe(true);
    });

    it('nunca incluye "Finanzas" ni "Configuración" (no existen módulos que los respalden)', () => {
        for (const area of Object.keys(AREAS)) {
            const etiquetas = seccionesPara(area, area === 'admin' ? 'admin' : 'organizador').map((i) => i.label.toLowerCase());
            expect(etiquetas.some((e) => e.includes('finanzas') || e.includes('configuraci'))).toBe(false);
        }
    });

    it('un rol sin acceso al área recibe un menú vacío', () => {
        expect(seccionesPara('admin', 'organizador')).toEqual([]);
        expect(seccionesPara('organizador', 'cliente')).toEqual([]);
        expect(seccionesPara('organizador', 'vendedor')).toEqual([]);
        expect(seccionesPara('inexistente', 'admin')).toEqual([]);
    });

    it('el admin también puede entrar al área de organizador (soporte), no al revés', () => {
        expect(puedeEntrarAArea('organizador', 'admin')).toBe(true);
        expect(puedeEntrarAArea('admin', 'organizador')).toBe(false);
        expect(puedeEntrarAArea('organizador', 'acceso')).toBe(false);
    });

    it('cada entrada tiene ruta única, ícono y etiqueta', () => {
        const todos = Object.keys(AREAS).flatMap((a) => seccionesPara(a, 'admin'));
        expect(new Set(todos.map((i) => `${i.to}`)).size).toBe(todos.length);
        todos.forEach((i) => { expect(i.icon).toBeTruthy(); expect(i.label.length).toBeGreaterThan(2); });
    });

    it('el área de operación en sitio ofrece a cada rol solo su herramienta', () => {
        expect(seccionesPara('sitio', 'vendedor').map((i) => i.to)).toEqual(['/pos', '/pos/mis-ventas']);   // el cajero suma «Mis ventas de hoy» (RF-30)
        expect(seccionesPara('sitio', 'acceso').map((i) => i.to)).toEqual(['/puerta']);
        expect(seccionesPara('sitio', 'organizador').map((i) => i.to)).toEqual(['/pos', '/puerta']);
        expect(seccionesPara('sitio', 'cliente')).toEqual([]);
    });

    describe('menú de cuenta por rol', () => {
        const etiquetas = (rol) => menuCuentaPara(rol).flat().map((i) => i.label);

        it('cliente: solo «Mi perfil» y «Mis boletos»; las solicitudes viven en el perfil', () => {
            expect(etiquetas('cliente')).toEqual(['Mi perfil', 'Mis boletos']);
        });

        it('«Mi perfil» va primero en todos los roles y nadie ofrece las solicitudes en el menú', () => {
            for (const rol of Object.keys(MENU_CUENTA)) {
                expect(etiquetas(rol)[0], rol).toBe('Mi perfil');
                expect(etiquetas(rol)).not.toContain('Solicitar ser organizador');
                expect(etiquetas(rol)).not.toContain('Mis solicitudes');
            }
        });

        it('los accesos del perfil conservan las solicitudes aunque salieran del menú', () => {
            const accesos = (rol, barra = []) => accesosPerfilPara(rol, barra).map((a) => a.to);
            expect(accesos('cliente', ['/', '/mis-boletos', '/perfil'])).toEqual(['/solicitud/nueva', '/mis-solicitudes']);
            expect(accesos('cliente', ['/mis-boletos', '/solicitud/nueva', '/mis-solicitudes'])).toEqual([]);
            expect(accesos('organizador', ['/organizador/dashboard', '/organizador/eventos', '/organizador/recintos', '/organizador/taquillas']))
                .toEqual(['/organizador/corte-caja', '/pos', '/puerta', '/mis-boletos', '/mis-solicitudes']);
        });

        it('admin: solo gobierno de la plataforma (Administración) y Cuenta; nada de operar recintos', () => {
            expect(menuCuentaPara('admin')).toHaveLength(3);
            expect(etiquetas('admin')).toEqual(['Mi perfil', 'Solicitudes', 'Usuarios', 'Bitácora de auditoría', 'Explorar cartelera']);
            const rutas = menuCuentaPara('admin').flat().map((i) => i.to);
            expect(rutas.some((r) => /^\/(organizador|pos|puerta|mis-boletos)/.test(r))).toBe(false);
        });

        it('menú ≠ permiso: el admin sigue pudiendo entrar por URL a las áreas del organizador y de sitio (O-D5)', () => {
            expect(puedeEntrarAArea('organizador', 'admin')).toBe(true);
            expect(puedeEntrarAArea('sitio', 'admin')).toBe(true);
        });

        it('organizador: su operación, taquillas y personal, herramientas de sitio y cuenta', () => {
            expect(etiquetas('organizador')).toEqual(['Mi perfil', 'Dashboard', 'Mis recintos', 'Eventos', 'Taquillas y personal', 'Corte de caja', 'Taquilla POS', 'Control de acceso', 'Mis boletos']);
        });

        it('vendedor solo ve la taquilla y personal de acceso solo la puerta', () => {
            expect(etiquetas('vendedor')).toEqual(['Mi perfil', 'Taquilla POS', 'Mis ventas de hoy']);
            expect(etiquetas('acceso')).toEqual(['Mi perfil', 'Control de acceso']);
        });

        it('un rol desconocido se trata como cliente y ninguna ruta de admin aparece fuera del admin', () => {
            expect(etiquetas('raro')).toEqual(etiquetas('cliente'));
            for (const rol of Object.keys(MENU_CUENTA).filter((r) => r !== 'admin')) {
                expect(menuCuentaPara(rol).flat().some((i) => i.to.startsWith('/admin'))).toBe(false);
            }
        });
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
