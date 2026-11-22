import {
    Building2, DoorOpen, FileText, Inbox, LayoutDashboard, ScrollText, Store, Ticket, UserRound, Users,
} from 'lucide-vue-next';

/**
 * Navegación declarativa. Un cambio de menú se hace aquí y en ningún otro archivo.
 *
 * - AREAS: secciones de cada módulo; salen como pestañas en la sub-barra bajo el Navbar corporativo.
 *   La sub-barra sigue al ÁREA de la ruta, no al rol: un admin que soporta a un organizador ve las pestañas del
 *   organizador. Una sección con `roles` solo se ofrece a esos roles.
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
            { label: 'Personal de puerta', to: '/organizador/personal-acceso', icon: DoorOpen },
            { label: 'Mis solicitudes', to: '/mis-solicitudes', icon: FileText },
        ],
    },
    sitio: {
        titulo: 'Operación en sitio',
        roles: ['vendedor', 'acceso', 'organizador', 'admin'],
        secciones: [
            { label: 'Punto de venta', to: '/pos', icon: Store, roles: ['vendedor', 'organizador', 'admin'] },
            { label: 'Control de acceso', to: '/puerta', icon: DoorOpen, roles: ['acceso', 'organizador', 'admin'] },
        ],
    },
};

const MIS_BOLETOS = { label: 'Mis boletos', to: '/mis-boletos', icon: Ticket };
const MI_PERFIL = { label: 'Mi perfil', to: '/perfil', icon: UserRound };
const SOLICITAR = { label: 'Solicitar ser organizador', to: '/solicitud/nueva', icon: Building2 };
const MIS_SOLICITUDES = { label: 'Mis solicitudes', to: '/mis-solicitudes', icon: FileText };
const POS = { label: 'Taquilla POS', to: '/pos', icon: Store };
const PUERTA = { label: 'Control de acceso', to: '/puerta', icon: DoorOpen };

/** Opciones del menú de cuenta por rol: arreglo de grupos. «Cerrar sesión» lo añade siempre el propio menú. */
export const MENU_CUENTA = {
    cliente: [[MIS_BOLETOS, MI_PERFIL], [SOLICITAR, MIS_SOLICITUDES]],
    admin: [AREAS.admin.secciones, [MI_PERFIL]],
    organizador: [
        [
            { label: 'Dashboard', to: '/organizador/dashboard', icon: LayoutDashboard },
            { label: 'Mis recintos', to: '/organizador/recintos', icon: Building2 },
            { label: 'Eventos', to: '/organizador/eventos', icon: Ticket },
            { label: 'Taquillas y personal', to: '/organizador/taquillas', icon: Store },
        ],
        [POS, PUERTA],
        [MIS_BOLETOS, MI_PERFIL, MIS_SOLICITUDES],
    ],
    vendedor: [[POS]],
    acceso: [[PUERTA]],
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
