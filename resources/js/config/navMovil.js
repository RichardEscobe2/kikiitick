import { Building2, Compass, DoorOpen, Inbox, LayoutDashboard, LogIn, Receipt, ScrollText, Store, Ticket, UserPlus, UserRound, Users } from 'lucide-vue-next';

/**
 * Pestañas de la barra inferior móvil por rol (máximo 5). Solo ofrece destinos: el permiso lo decide el servidor.
 * `tambien`: prefijos de otras pantallas que mantienen la pestaña activa.
 */
const PERFIL = { label: 'Perfil', to: '/perfil', icon: UserRound };

export const PESTANAS_MOVIL = {
    invitado: [
        { label: 'Explorar', to: '/', icon: Compass },
        { label: 'Ingresar', to: '/login', icon: LogIn },
        { label: 'Registrarme', to: '/registro', icon: UserPlus },
    ],
    cliente: [
        { label: 'Explorar', to: '/', icon: Compass },
        { label: 'Boletos', to: '/mis-boletos', icon: Ticket },
        // «Mis solicitudes» y el alta como organizador se abren desde Perfil.
        { ...PERFIL, tambien: ['/mis-solicitudes', '/solicitud'] },
    ],
    organizador: [
        { label: 'Inicio', to: '/organizador/dashboard', icon: LayoutDashboard },
        { label: 'Eventos', to: '/organizador/eventos', icon: Ticket },
        { label: 'Recintos', to: '/organizador/recintos', icon: Building2 },
        { label: 'Taquillas', to: '/organizador/taquillas', icon: Store, tambien: ['/organizador/corte-caja', '/organizador/personal-acceso'] },
        PERFIL,
    ],
    vendedor: [
        { label: 'Vender', to: '/pos', icon: Store },
        { label: 'Mis ventas', to: '/pos/mis-ventas', icon: Receipt },
        PERFIL,
    ],
    acceso: [
        { label: 'Escáner', to: '/puerta', icon: DoorOpen },
        PERFIL,
    ],
    admin: [
        { label: 'Solicitudes', to: '/admin/solicitudes', icon: Inbox },
        { label: 'Usuarios', to: '/admin/usuarios', icon: Users },
        { label: 'Bitácora', to: '/admin/auditoria', icon: ScrollText },
        PERFIL,
    ],
};

/** Sin sesión: invitado. Un rol desconocido se trata como cliente. */
export function pestanasPara(autenticado, rol) {
    if (!autenticado) return PESTANAS_MOVIL.invitado;

    return PESTANAS_MOVIL[rol] ?? PESTANAS_MOVIL.cliente;
}

/** La pestaña activa es la del prefijo más largo que coincide («/pos/mis-ventas» no marca «Vender»). */
export function pestanaActiva(pestanas, ruta) {
    let mejor = null;
    let largo = 0;
    for (const p of pestanas) {
        for (const prefijo of [p.to, ...(p.tambien ?? [])]) {
            const coincide = ruta === prefijo || (prefijo !== '/' && ruta.startsWith(`${prefijo}/`));
            if (coincide && prefijo.length > largo) {
                mejor = p.to;
                largo = prefijo.length;
            }
        }
    }

    return mejor;
}
