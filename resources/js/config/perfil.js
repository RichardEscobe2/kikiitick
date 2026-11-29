import { Building2, FileText, FolderOpen, KeyRound, Receipt, ShoppingBag, UserRound } from 'lucide-vue-next';
import { sinSolicitudAbierta } from '../router/guards';

/**
 * Secciones de «Mi perfil»: una sola definición para las rutas, el panel lateral (escritorio) y las filas (móvil).
 * Sin `roles`, la sección es de todos. `tono` colorea el contenedor del icono.
 */
export const SECCIONES_PERFIL = [
    { slug: 'datos', nombre: 'PerfilDatos', grupo: 'cuenta', icono: UserRound, tono: 'marca', titulo: 'Datos personales', menu: 'Datos personales y teléfono', descripcion: 'Tu nombre y el teléfono de tu cuenta.' },
    { slug: 'seguridad', nombre: 'PerfilSeguridad', grupo: 'cuenta', icono: KeyRound, tono: 'ambar', titulo: 'Contraseña', fila: 'Cambiar contraseña', menu: 'Seguridad y contraseña', descripcion: 'Actualiza tu clave con un código de verificación (OTP).' },
    { slug: 'fiscales', nombre: 'PerfilFiscales', grupo: 'documentos', icono: Receipt, tono: 'verde', roles: ['cliente', 'organizador'], titulo: 'Datos fiscales', menu: 'Datos fiscales (CFDI)', descripcion: '' },
    { slug: 'expediente', nombre: 'PerfilExpediente', grupo: 'documentos', icono: FolderOpen, tono: 'cielo', roles: ['organizador'], titulo: 'Expediente', menu: 'Expediente y contratos', descripcion: 'Tus documentos vigentes y las solicitudes de actualización.' },
    { slug: 'compras', nombre: 'PerfilCompras', grupo: 'documentos', icono: ShoppingBag, tono: 'cielo', roles: ['cliente'], titulo: 'Mis compras', menu: 'Resumen de compras', descripcion: 'Boletos activos, órdenes pagadas y total.' },
];

/**
 * Solo escritorio y solo cliente: el alta de organizador y sus solicitudes dentro del panel derecho. En móvil y en la app
 * siguen siendo las pantallas propias (`/solicitud/nueva`, `/mis-solicitudes`), que además conservan sus enlaces.
 */
export const SECCIONES_SOLICITUD = [
    { slug: 'solicitar-organizador', icono: Building2, menu: 'Solicitar ser organizador', descripcion: 'Vende boletos en tus propios recintos.' },
    { slug: 'mis-solicitudes', icono: FileText, menu: 'Mis solicitudes', descripcion: 'Estado de tus solicitudes y cotizaciones.' },
];

/** Pantallas de esas secciones: [ruta, nombre, sección, paso del asistente, pantalla equivalente fuera del perfil]. */
const PANTALLAS_SOLICITUD = [
    ['solicitar-organizador', 'PerfilSolicitar', 'solicitar-organizador', 'datos', '/solicitud/nueva'],
    ['solicitar-organizador/recintos', 'PerfilSolicitarRecintos', 'solicitar-organizador', 'recintos', '/solicitud/nueva/recintos'],
    ['mis-solicitudes', 'PerfilSolicitudes', 'mis-solicitudes', null, '/mis-solicitudes'],
    ['mis-solicitudes/:id', 'PerfilSolicitud', 'mis-solicitudes', 'cotizacion', '/mis-solicitudes/:id'],
];

/** Un rol desconocido se trata como cliente. */
export function seccionesPerfil(rol, { escritorio = false } = {}) {
    const conocido = ['cliente', 'organizador', 'vendedor', 'acceso', 'admin'].includes(rol) ? rol : 'cliente';

    const propias = SECCIONES_PERFIL.filter((s) => !s.roles || s.roles.includes(conocido));

    return escritorio && conocido === 'cliente' ? [...propias, ...SECCIONES_SOLICITUD] : propias;
}

/** «/perfil» y una ruta por sección: en móvil son sub-pantallas a pantalla completa; en escritorio, el panel derecho. */
export function rutasPerfil(component) {
    return [
        { path: '/perfil', name: 'Perfil', component, meta: { tituloMovil: 'Mi perfil', requiresAuth: true } },
        ...SECCIONES_PERFIL.map((s) => ({
            path: `/perfil/${s.slug}`, name: s.nombre, component,
            meta: { tituloMovil: s.titulo, requiresAuth: true, sinBarra: true, seccion: s.slug, ...(s.roles ? { roles: s.roles } : {}) },
        })),
        ...PANTALLAS_SOLICITUD.map(([ruta, name, seccion, paso, independiente]) => ({
            path: `/perfil/${ruta}`, name, component,
            meta: { tituloMovil: 'Mi perfil', requiresAuth: true, roles: ['cliente'], seccion, enPerfil: true, independiente, ...(paso ? { pasoSolicitud: paso } : {}) },
            ...(seccion === 'solicitar-organizador' ? { beforeEnter: sinSolicitudAbierta } : {}),
        })),
    ];
}
