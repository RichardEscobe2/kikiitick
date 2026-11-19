import { describe, expect, it } from 'vitest';
import router, { resolverAcceso } from '../index';

const ROLES = ['admin', 'organizador', 'vendedor', 'acceso', 'cliente'];
const ruta = (path) => router.resolve(path);
const decision = (path, rol) => resolverAcceso(ruta(path), { autenticado: rol !== null, rol: rol ?? 'cliente' });

describe('mapa de rutas', () => {
    it('ya no usa MainLayout: cada ruta cuelga de uno de los 5 layouts', () => {
        const layouts = new Set(router.getRoutes().filter((r) => r.meta.layout).map((r) => r.meta.layout));
        expect([...layouts].sort()).toEqual(['backoffice', 'checkout', 'onboarding', 'public', 'sitio']);
        for (const r of router.getRoutes().filter((x) => x.name && x.children.length === 0)) {
            expect(ruta(r.path.replace(/:\w+\(.*\)\*/, 'x').replace(/:\w+/g, '1')).matched[0].meta.layout, `layout de ${String(r.name)}`).toBeTruthy();
        }
    });

    it.each([
        ['/', 'public'], ['/evento/5', 'public'], ['/login', 'public'], ['/perfil', 'public'], ['/mis-boletos', 'public'],
        ['/checkout/5', 'checkout'], ['/confirmacion/9', 'checkout'], ['/ficha-oxxo/9', 'checkout'],
        ['/solicitud/nueva', 'onboarding'], ['/solicitud/nueva/recintos', 'onboarding'], ['/mis-solicitudes', 'onboarding'], ['/mis-solicitudes/3', 'onboarding'],
        ['/admin/solicitudes', 'backoffice'], ['/admin/solicitudes/7', 'backoffice'], ['/admin/usuarios', 'backoffice'], ['/admin/auditoria', 'backoffice'],
        ['/organizador/dashboard', 'backoffice'], ['/organizador/recintos', 'backoffice'], ['/organizador/eventos', 'backoffice'],
        ['/organizador/taquillas', 'backoffice'], ['/organizador/personal-acceso', 'backoffice'],
        ['/pos', 'sitio'], ['/puerta', 'sitio'],
    ])('%s usa el layout %s', (path, layout) => {
        expect(ruta(path).matched[0].meta.layout).toBe(layout);
    });

    it('cada ruta con nombre se resuelve a sí misma (un layout padre no tapa a su hija: bug de "/" en blanco)', () => {
        const nombradas = router.getRoutes().filter((r) => r.name && !r.path.includes(':'));
        expect(nombradas.length).toBeGreaterThan(15);
        for (const r of nombradas) expect(router.resolve(r.path).name, r.path).toBe(r.name);
        expect(router.resolve('/').name).toBe('Home');
    });

    it('la ruta interna de cada layout no se puede visitar: redirige al inicio', () => {
        for (const lay of ['public', 'checkout', 'onboarding', 'backoffice', 'sitio']) {
            expect(router.getRoutes().find((r) => r.path === `/__layout/${lay}`).redirect, lay).toBe('/');
        }
    });

    it('conserva los nombres de ruta que ya usan las vistas', () => {
        for (const nombre of ['Home', 'EventoLanding', 'EventoCheckout', 'ConfirmacionCompra', 'FichaOxxo', 'Login', 'Register', 'SolicitudNueva', 'SolicitudRecintos', 'MiSolicitud',
            'VerificarCodigo', 'forgot-password', 'reset-password', 'Perfil', 'MisBoletos', 'POSTaquilla', 'DashboardOrganizador', 'ControlAcceso', 'AdminUsuarios']) {
            expect(router.hasRoute(nombre), nombre).toBe(true);
        }
    });

    it('el backoffice declara su área y las migas; las herramientas de sitio, su título; el checkout, su paso', () => {
        expect(ruta('/admin/usuarios').meta.area).toBe('admin');
        expect(ruta('/organizador/recintos').meta.area).toBe('organizador');
        expect(ruta('/admin/usuarios').meta.migas.length).toBeGreaterThan(0);
        expect(ruta('/pos').meta.titulo).toBe('Punto de venta');
        expect(ruta('/puerta').meta.titulo).toBe('Control de acceso');
        expect(ruta('/checkout/1').meta.paso).toBe('pago');
        expect(ruta('/confirmacion/1').meta.paso).toBe('confirmacion');
        expect(ruta('/solicitud/nueva').meta.pasoSolicitud).toBe('datos');
        expect(ruta('/solicitud/nueva/recintos').meta.pasoSolicitud).toBe('recintos');
        expect(ruta('/mis-solicitudes/4').meta.pasoSolicitud).toBe('cotizacion');
        expect(ruta('/checkout/1').meta.temporizador).toBe(true);
    });

    it('una ruta desconocida cae en una página 404 dentro del sitio público', () => {
        const r = ruta('/esto/no/existe');
        expect(r.name).toBe('NotFound');
        expect(r.matched[0].meta.layout).toBe('public');
    });

    it('/organizador sigue funcionando y lleva al dashboard', () => {
        expect(router.getRoutes().find((r) => r.path === '/organizador').redirect).toBe('/organizador/dashboard');
    });

    it('las pantallas heredadas (backoffice y sitio) fuerzan modo claro; las migradas y nuevas aceptan claro y oscuro', () => {
        for (const path of ['/organizador/dashboard', '/organizador/recintos', '/pos', '/puerta']) {
            expect(ruta(path).meta.claroForzado, path).toBe(true);
        }
        for (const path of ['/', '/evento/1', '/login', '/registro', '/perfil', '/mis-boletos', '/checkout/1', '/confirmacion/1', '/ficha-oxxo/1', '/solicitud/nueva', '/mis-solicitudes/1', '/admin/usuarios', '/admin/solicitudes', '/admin/auditoria', '/organizador/personal-acceso', '/ruta/que/no/existe']) {
            expect(ruta(path).meta.claroForzado, path).toBeFalsy();
        }
    });

    it('todos los roles declarados en meta existen', () => {
        for (const r of router.getRoutes()) for (const rol of r.meta.roles ?? []) expect(ROLES).toContain(rol);
    });
});

describe('guardia de acceso por rol', () => {
    it('un invitado solo entra a lo público y se le manda a iniciar sesión con regreso', () => {
        expect(decision('/', null)).toBe(true);
        expect(decision('/evento/1', null)).toBe(true);
        expect(decision('/login', null)).toBe(true);
        const d = decision('/admin/solicitudes', null);
        expect(d.name).toBe('Login');
        expect(d.query.redirect).toBe('/admin/solicitudes');
        expect(decision('/mis-boletos', null).name).toBe('Login');
        expect(decision('/pos', null).name).toBe('Login');
    });

    it('un usuario con sesión no vuelve a las pantallas de invitado: va a su inicio', () => {
        expect(decision('/login', 'cliente')).toEqual({ path: '/' });
        expect(decision('/registro', 'admin')).toEqual({ path: '/admin/solicitudes' });
        expect(decision('/login', 'acceso')).toEqual({ path: '/puerta' });
    });

    it.each([
        ['/admin/solicitudes', { admin: true, organizador: '/organizador/dashboard', vendedor: '/pos', acceso: '/puerta', cliente: '/' }],
        ['/admin/usuarios', { admin: true, organizador: '/organizador/dashboard', vendedor: '/pos', acceso: '/puerta', cliente: '/' }],
        ['/organizador/dashboard', { admin: true, organizador: true, vendedor: '/pos', acceso: '/puerta', cliente: '/' }],
        ['/organizador/personal-acceso', { admin: true, organizador: true, vendedor: '/pos', acceso: '/puerta', cliente: '/' }],
        ['/pos', { admin: true, organizador: true, vendedor: true, acceso: '/puerta', cliente: '/' }],
        ['/puerta', { admin: true, organizador: true, vendedor: '/pos', acceso: true, cliente: '/' }],
        ['/mis-solicitudes', { admin: '/admin/solicitudes', organizador: true, vendedor: '/pos', acceso: '/puerta', cliente: true }],
        ['/solicitud/nueva', { admin: '/admin/solicitudes', organizador: true, vendedor: '/pos', acceso: '/puerta', cliente: true }],
        ['/mis-boletos', { admin: true, organizador: true, vendedor: true, acceso: true, cliente: true }],
    ])('%s según el rol', (path, esperado) => {
        for (const rol of ROLES) {
            const d = decision(path, rol);
            const quiere = esperado[rol];
            if (quiere === true) expect(d, `${rol} → ${path}`).toBe(true);
            else expect(d, `${rol} → ${path}`).toEqual({ path: quiere });
        }
    });

    it('el rol acceso solo puede validar boletos: no vende ni administra', () => {
        expect(decision('/puerta', 'acceso')).toBe(true);
        expect(decision('/pos', 'acceso')).toEqual({ path: '/puerta' });
        expect(decision('/admin/usuarios', 'acceso')).toEqual({ path: '/puerta' });
    });

    it('el cajero (vendedor) vende pero ya no valida boletos (R-02)', () => {
        expect(decision('/pos', 'vendedor')).toBe(true);
        expect(decision('/puerta', 'vendedor')).toEqual({ path: '/pos' });
    });

    it('ningún destino de redirección por rol manda a otra redirección (sin bucles)', () => {
        for (const rol of ROLES) {
            for (const r of router.getRoutes().filter((x) => x.meta.roles && !x.path.includes(':'))) {
                const d = resolverAcceso(router.resolve(r.path), { autenticado: true, rol });
                if (d && d !== true && d.path) expect(resolverAcceso(router.resolve(d.path), { autenticado: true, rol }), `${rol}: ${r.path} → ${d.path}`).toBe(true);
            }
        }
    });
});
