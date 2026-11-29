import { FolderOpen, KeyRound, Receipt, ShoppingBag, UserRound } from 'lucide-vue-next';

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

/** Un rol desconocido se trata como cliente. */
export function seccionesPerfil(rol) {
    const conocido = ['cliente', 'organizador', 'vendedor', 'acceso', 'admin'].includes(rol) ? rol : 'cliente';

    return SECCIONES_PERFIL.filter((s) => !s.roles || s.roles.includes(conocido));
}

/** «/perfil» y una ruta por sección: en móvil son sub-pantallas a pantalla completa; en escritorio, el panel derecho. */
export function rutasPerfil(component) {
    return [
        { path: '/perfil', name: 'Perfil', component, meta: { tituloMovil: 'Mi perfil', requiresAuth: true } },
        ...SECCIONES_PERFIL.map((s) => ({
            path: `/perfil/${s.slug}`, name: s.nombre, component,
            meta: { tituloMovil: s.titulo, requiresAuth: true, sinBarra: true, seccion: s.slug, ...(s.roles ? { roles: s.roles } : {}) },
        })),
    ];
}
