import {
    Building2, DoorOpen, FileText, Inbox, LayoutDashboard, ScrollText, Store, Ticket, Users,
} from 'lucide-vue-next';

/**
 * Menú declarativo por ÁREA del backoffice (no por rol): un admin que entra a una pantalla de organizador ve el
 * menú de organizador. Un cambio de navegación se hace aquí y en ningún otro archivo.
 * No hay entradas de "Finanzas" ni "Configuración": no existen módulos que las respalden.
 */
export const AREAS = {
    admin: {
        titulo: 'Administración',
        roles: ['admin'],
        grupos: [{
            titulo: 'Administración',
            items: [
                { label: 'Solicitudes', to: '/admin/solicitudes', icon: Inbox },
                { label: 'Usuarios', to: '/admin/usuarios', icon: Users },
                { label: 'Bitácora de auditoría', to: '/admin/auditoria', icon: ScrollText },
            ],
        }],
    },
    organizador: {
        titulo: 'Organizador',
        roles: ['organizador', 'admin'],
        grupos: [{
            titulo: 'Mi operación',
            items: [
                { label: 'Dashboard', to: '/organizador/dashboard', icon: LayoutDashboard },
                { label: 'Mis recintos', to: '/organizador/recintos', icon: Building2 },
                { label: 'Eventos', to: '/organizador/eventos', icon: Ticket },
                { label: 'Taquillas', to: '/organizador/taquillas', icon: Store },
                { label: 'Personal de puerta', to: '/organizador/personal-acceso', icon: DoorOpen },
                { label: 'Mis solicitudes', to: '/mis-solicitudes', icon: FileText },
            ],
        }],
    },
};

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

/** Grupos de menú del área que el rol puede ver (vacío si no tiene acceso). */
export function menuPara(area, rol) {
    return puedeEntrarAArea(area, rol) ? AREAS[area].grupos : [];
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
