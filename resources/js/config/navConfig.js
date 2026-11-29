import {
    Building2, Compass, DoorOpen, FileText, Inbox, LayoutDashboard, Receipt, ScrollText, Store, Ticket, UserRound, Users, Wallet,
} from 'lucide-vue-next';

/**
 * Navegación declarativa. Un cambio de menú se hace aquí y en ningún otro archivo.
 *
 * - AREAS: módulos y los roles con acceso (guardas de ruta). Solo «sitio» muestra sus secciones como sub-barra
 *   (herramientas con estado de conexión); administración y panel del organizador navegan desde el menú de cuenta.
 *   Una sección con `roles` solo se ofrece a esos roles.
 * - MENU_CUENTA: opciones del menú desplegable del Navbar por rol (grupos separados por una línea).
 * No hay entradas de "Finanzas" ni "Configuración": no existen módulos que las respalden.
 */
export const AREAS = {
    admin: {
        titulo: 'Administración',
        roles: ['admin'],
        secciones: [
            { label: 'Solicitudes', to: '/admin/solicitudes', icon: Inbox },
            { label: 'Usuarios', to: '/admin/usuarios', icon: Users },
            { label: 'Bitácora de auditoría', to: '/admin/auditoria', icon: ScrollText },
        ],
    },
    organizador: {
        titulo: 'Panel del organizador',
        roles: ['organizador', 'admin'],
        secciones: [
            { label: 'Dashboard', to: '/organizador/dashboard', icon: LayoutDashboard },
            { label: 'Mis recintos', to: '/organizador/recintos', icon: Building2 },
            { label: 'Eventos', to: '/organizador/eventos', icon: Ticket },
            { label: 'Taquillas', to: '/organizador/taquillas', icon: Store },
            { label: 'Corte de caja', to: '/organizador/corte-caja', icon: Wallet },
            { label: 'Personal de puerta', to: '/organizador/personal-acceso', icon: DoorOpen },
            { label: 'Mis solicitudes', to: '/mis-solicitudes', icon: FileText },
        ],
    },
    sitio: {
        titulo: 'Operación en sitio',
        roles: ['vendedor', 'acceso', 'organizador', 'admin'],
        secciones: [
            { label: 'Punto de venta', to: '/pos', icon: Store, roles: ['vendedor', 'organizador', 'admin'] },
            { label: 'Mis ventas de hoy', to: '/pos/mis-ventas', icon: Receipt, roles: ['vendedor'] },
            { label: 'Control de acceso', to: '/puerta', icon: DoorOpen, roles: ['acceso', 'organizador', 'admin'] },
        ],
    },
};

const MIS_BOLETOS = { label: 'Mis boletos', to: '/mis-boletos', icon: Ticket };
const MI_PERFIL = { label: 'Mi perfil', to: '/perfil', icon: UserRound };
const SOLICITAR = { label: 'Solicitar ser organizador', to: '/solicitud/nueva', icon: Building2 };
const MIS_SOLICITUDES = { label: 'Mis solicitudes', to: '/mis-solicitudes', icon: FileText };
const EXPLORAR = { label: 'Explorar cartelera', to: '/', icon: Compass };
const DASHBOARD = { label: 'Dashboard', to: '/organizador/dashboard', icon: LayoutDashboard };
const RECINTOS = { label: 'Mis recintos', to: '/organizador/recintos', icon: Building2 };
const EVENTOS = { label: 'Eventos', to: '/organizador/eventos', icon: Ticket };
const TAQUILLAS = { label: 'Taquillas y personal', to: '/organizador/taquillas', icon: Store };
const POS = { label: 'Taquilla POS', to: '/pos', icon: Store };
const MIS_VENTAS = { label: 'Mis ventas de hoy', to: '/pos/mis-ventas', icon: Receipt };
const CORTE = { label: 'Corte de caja', to: '/organizador/corte-caja', icon: Wallet };
const PUERTA = { label: 'Control de acceso', to: '/puerta', icon: DoorOpen };

/** Accesos de solicitudes que solo se ofrecen desde «Mi perfil». */
const SOLICITUDES_DEL_PERFIL = { cliente: [SOLICITAR, MIS_SOLICITUDES], organizador: [MIS_SOLICITUDES] };

/** Texto de apoyo de cada acceso rápido de «Mi perfil». */
const DETALLE_ACCESO = {
    '/solicitud/nueva': 'Vende boletos en tus propios recintos',
    '/mis-solicitudes': 'Estado de tus solicitudes y cotizaciones',
    '/organizador/corte-caja': 'Arqueo y efectivo de tus taquillas',
    '/pos': 'Vende boletos en ventanilla',
    '/puerta': 'Escanea y valida boletos',
    '/mis-boletos': 'Tus compras y códigos QR',
    '/': 'Eventos publicados',
};

/**
 * Accesos rápidos de «Mi perfil»: los destinos del menú de cuenta que no están en la barra inferior del rol.
 * El cajero y la puerta, cuyos destinos ya están en la barra, conservan su acceso principal.
 */
export function accesosPerfilPara(rol, enBarra = [], taquilla = '') {
    if (rol === 'vendedor') {
        return [{ ...MIS_VENTAS, label: 'Mi caja', icon: Wallet, detalle: `Caja: ${taquilla || 'Sin asignar'} · Mis ventas de hoy` }];
    }
    const extras = SOLICITUDES_DEL_PERFIL[MENU_CUENTA[rol] ? rol : 'cliente'] ?? [];
    const lista = rol === 'acceso' ? [PUERTA] : [...menuCuentaPara(rol).flat(), ...extras].filter((a) => a.to !== MI_PERFIL.to && !enBarra.includes(a.to));

    return lista.map((a) => ({ ...a, detalle: DETALLE_ACCESO[a.to] ?? '' }));
}

/**
 * Opciones del menú de cuenta por rol: arreglo de grupos. «Mi perfil» va primero; «Cerrar sesión» lo añade el propio menú.
 * El alta de organizador y «Mis solicitudes» viven dentro de «Mi perfil», no aquí. Los roles operativos conservan los
 * destinos de su área porque en escritorio no tienen otra navegación.
 */
export const MENU_CUENTA = {
    cliente: [[MI_PERFIL, MIS_BOLETOS]],
    // El admin gobierna la plataforma B2B, no opera recintos ni eventos ni taquillas: su menú es de gobierno. Conserva por
    // RBAC el acceso por URL a las áreas del organizador y de sitio (soporte técnico), pero no las ofrece aquí (menú ≠ permiso).
    admin: [
        [MI_PERFIL],
        AREAS.admin.secciones,
        [EXPLORAR],
    ],
    organizador: [
        [MI_PERFIL],
        [DASHBOARD, RECINTOS, EVENTOS, TAQUILLAS, CORTE],
        [POS, PUERTA],
        [MIS_BOLETOS],
    ],
    vendedor: [[MI_PERFIL], [POS, MIS_VENTAS]],
    acceso: [[MI_PERFIL], [PUERTA]],
};

/** Grupos del menú de cuenta del rol (un rol desconocido se trata como cliente). */
export function menuCuentaPara(rol) {
    return MENU_CUENTA[rol] ?? MENU_CUENTA.cliente;
}

export const ROLES_ETIQUETA = {
    admin: 'Administrador',
    organizador: 'Organizador',
    vendedor: 'Cajero',
    acceso: 'Personal de puerta',
    cliente: 'Cliente',
};

export function puedeEntrarAArea(area, rol) {
    return AREAS[area]?.roles.includes(rol) ?? false;
}

/** Secciones (pestañas) del área que el rol puede ver (vacío si no tiene acceso). */
export function seccionesPara(area, rol) {
    if (!puedeEntrarAArea(area, rol)) return [];

    return AREAS[area].secciones.filter((s) => !s.roles || s.roles.includes(rol));
}

/** Dónde aterriza cada rol tras iniciar sesión o al intentar entrar a una ruta que no le corresponde. */
export function homeParaRol(rol) {
    return {
        admin: '/admin/solicitudes',
        organizador: '/organizador/dashboard',
        vendedor: '/pos',
        acceso: '/puerta',
    }[rol] ?? '/';
}
