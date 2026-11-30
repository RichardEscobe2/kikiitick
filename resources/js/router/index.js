import { CONTRATO_AMPLIACION, CONTRATO_ORGANIZADORES, AVISO_PRIVACIDAD, TERMINOS_USO } from '../utils/textosLegales';
import { createRouter, createWebHistory } from 'vue-router';
import { useAuth } from '../composables/useAuth';
import { homeParaRol } from '../config/navConfig';
import { sinSolicitudAbierta } from './guards';
import { rutasPerfil } from '../config/perfil';

/*
 * Rutas anidadas por LAYOUT (plan 17, §4 capa 4). Cada layout es un registro padre con una ruta interna única
 * (/__layout/<nombre>) e hijos con ruta ABSOLUTA. El padre NO puede ser '' ni '/': una ruta padre con componente es
 * "resolvible" y taparía a la hija '/' (la home quedaba en blanco). Todo se carga bajo demanda con import().
 *   public · checkout · onboarding · backoffice · sitio
 * `meta` que entiende la app:
 *   requiresAuth / guestOnly / roles   → guardia (resolverAcceso)
 *   area, migas                        → BackofficeLayout (menú y migas)
 *   titulo                             → OperacionSitioLayout
 *   paso / temporizador                → CheckoutLayout
 *   pasoSolicitud                      → OnboardingB2BLayout
 *   beforeEnter: sinSolicitudAbierta   → alta B2B (RN-25, ver ./guards.js)
 */

const SOLO_CLIENTES_Y_ORGANIZADORES = ['cliente', 'organizador'];
const STAFF_ORGANIZADOR = ['organizador', 'admin'];

const routes = [
    // El alta de organizador es un solo flujo: el antiguo formulario público ahora es el wizard.
    { path: '/registro-organizador', redirect: '/solicitud/nueva' },
    {
        path: '/__layout/public',
        redirect: '/',
        component: () => import('../Layouts/PublicLayout.vue'),
        meta: { layout: 'public' },
        children: [
            { path: '/', name: 'Home', component: () => import('../Views/Home.vue'), meta: {} },
            { path: '/evento/:id', name: 'EventoLanding', component: () => import('../Views/EventoLanding.vue'), meta: { sinBarra: true, pantallaFija: true, tituloMovil: 'Evento'} },
            { path: '/login', name: 'Login', component: () => import('../Views/Login.vue'), meta: { tituloMovil: 'Iniciar sesión', avisoEnTarjeta: true, guestOnly: true } },
            { path: '/registro', name: 'Register', component: () => import('../Views/Register.vue'), meta: { tituloMovil: 'Crear cuenta', avisoEnTarjeta: true, guestOnly: true } },
            { path: '/verificar-codigo', name: 'VerificarCodigo', component: () => import('../Views/VerifyCode.vue'), meta: { guestOnly: true } },
            { path: '/forgot-password', name: 'forgot-password', component: () => import('../Views/ForgotPasswordView.vue'), meta: { avisoEnTarjeta: true, guestOnly: true } },
            { path: '/reset-password', name: 'reset-password', component: () => import('../Views/ResetPasswordView.vue'), meta: { guestOnly: true } },
            ...rutasPerfil(() => import('../Views/Perfil.vue')),
            // Textos legales públicos (se abren en pestaña nueva desde los formularios).
            { path: '/terminos', name: 'Terminos', component: () => import('../Views/PaginaLegal.vue'), props: { titulo: 'Términos y Condiciones de Uso de KikiiTick', subtitulo: 'Para compradores y usuarios de la plataforma', secciones: TERMINOS_USO }, meta: { tituloMovil: 'Términos'} },
            { path: '/privacidad', name: 'Privacidad', component: () => import('../Views/PaginaLegal.vue'), props: { titulo: 'Aviso de privacidad integral', subtitulo: 'Cómo tratamos tus datos personales', secciones: AVISO_PRIVACIDAD, conContacto: true }, meta: { tituloMovil: 'Privacidad' } },
            { path: '/contrato-organizadores', name: 'ContratoOrganizadores', component: () => import('../Views/PaginaLegal.vue'), props: { titulo: 'Contrato de Prestación de Servicios de Boletaje y Gestión de Recintos', subtitulo: 'Para organizadores de eventos', secciones: CONTRATO_ORGANIZADORES, conVersion: true }, meta: {} },
            { path: '/contrato-ampliacion', name: 'ContratoAmpliacion', component: () => import('../Views/PaginaLegal.vue'), props: { titulo: 'Adenda / Contrato de Ampliación de Recintos y Capacidad', subtitulo: 'Para organizadores que amplían sus recintos', secciones: CONTRATO_AMPLIACION, conVersion: true }, meta: {} },
            { path: '/terminos-organizadores', redirect: '/contrato-organizadores' },
            { path: '/mis-boletos', name: 'MisBoletos', component: () => import('../Views/MisBoletos.vue'), meta: { tituloMovil: 'Mis Boletos', requiresAuth: true } },
            { path: '/:pathMatch(.*)*', name: 'NotFound', component: () => import('../Views/NotFound.vue') },
        ],
    },
    {
        path: '/__layout/checkout',
        redirect: '/',
        component: () => import('../Layouts/CheckoutLayout.vue'),
        meta: { layout: 'checkout' },
        children: [
            { path: '/checkout/:id', name: 'EventoCheckout', component: () => import('../Views/EventoCheckout.vue'), meta: { tituloMovil: 'Pago', paso: 'pago', temporizador: true, compacto: true } },
            { path: '/confirmacion/:ordenId', name: 'ConfirmacionCompra', component: () => import('../Views/ConfirmacionCompra.vue'), meta: { tituloMovil: 'Tu orden', requiresAuth: true, paso: 'confirmacion' } },
            { path: '/ficha-oxxo/:ordenId', name: 'FichaOxxo', component: () => import('../Views/FichaOxxo.vue'), meta: { tituloMovil: 'Ficha de pago', requiresAuth: true, paso: 'pago' } },
        ],
    },
    {
        path: '/__layout/onboarding',
        redirect: '/',
        component: () => import('../Layouts/OnboardingB2BLayout.vue'),
        meta: { layout: 'onboarding' },
        children: [
            { path: '/solicitud/nueva', name: 'SolicitudNueva', component: () => import('../Views/solicitud/PasoDatosFiscales.vue'), meta: { tituloMovil: 'Solicitud', requiresAuth: true, roles: SOLO_CLIENTES_Y_ORGANIZADORES, pasoSolicitud: 'datos' }, beforeEnter: sinSolicitudAbierta },
            { path: '/solicitud/nueva/recintos', name: 'SolicitudRecintos', component: () => import('../Views/solicitud/PasoRecintos.vue'), meta: { tituloMovil: 'Recintos', requiresAuth: true, roles: SOLO_CLIENTES_Y_ORGANIZADORES, pasoSolicitud: 'recintos' }, beforeEnter: sinSolicitudAbierta },
            { path: '/mis-solicitudes', name: 'MisSolicitudes', component: () => import('../Views/solicitud/MisSolicitudes.vue'), meta: { tituloMovil: 'Mis solicitudes', requiresAuth: true, roles: SOLO_CLIENTES_Y_ORGANIZADORES } },
            { path: '/mis-solicitudes/:id', name: 'MiSolicitud', component: () => import('../Views/solicitud/MiSolicitud.vue'), meta: { tituloMovil: 'Mi solicitud', requiresAuth: true, roles: SOLO_CLIENTES_Y_ORGANIZADORES, pasoSolicitud: 'cotizacion' } },
        ],
    },
    {
        path: '/__layout/backoffice',
        redirect: '/',
        component: () => import('../Layouts/BackofficeLayout.vue'),
        meta: { layout: 'backoffice' },
        children: [
            // — Administración —
            { path: '/admin/solicitudes', name: 'AdminSolicitudes', component: () => import('../Views/admin/Solicitudes.vue'), meta: { tituloMovil: 'Solicitudes', requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Administración' }, { label: 'Solicitudes' }] } },
            { path: '/admin/solicitudes/:id', name: 'AdminSolicitud', component: () => import('../Views/admin/SolicitudExpediente.vue'), meta: { tituloMovil: 'Expediente', requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Solicitudes', to: '/admin/solicitudes' }, { label: 'Expediente' }] } },
            { path: '/admin/usuarios', name: 'AdminUsuarios', component: () => import('../Views/admin/Usuarios.vue'), meta: { requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Administración' }, { label: 'Usuarios' }] } },
            { path: '/admin/auditoria', name: 'AdminAuditoria', component: () => import('../Views/admin/Auditoria.vue'), meta: { tituloMovil: 'Bitácora', requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Administración' }, { label: 'Bitácora de auditoría' }] } },
            // — Organizador —
            { path: '/organizador', redirect: '/organizador/dashboard' },
            { path: '/organizador/dashboard', name: 'DashboardOrganizador', component: () => import('../Views/organizador/Dashboard.vue'), meta: { tituloMovil: 'Inicio', requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Dashboard' }] } },
            { path: '/organizador/recintos', name: 'OrganizadorRecintos', component: () => import('../Views/organizador/Recintos.vue'), meta: { tituloMovil: 'Recintos', accionMovil: { etiqueta: 'Ampliar', nombre: 'Solicitar ampliación', ruta: 'SolicitudNueva', tono: 'primaria', roles: ['organizador'] }, requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Mis recintos' }] } },
            { path: '/organizador/recintos/:id/plano', name: 'OrganizadorEditorPlano', component: () => import('../Views/organizador/EditorPlano.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Mis recintos', to: '/organizador/recintos' }, { label: 'Plano' }] } },
            { path: '/organizador/eventos', name: 'OrganizadorEventos', component: () => import('../Views/organizador/Eventos.vue'), meta: { accionMovil: { etiqueta: 'Nuevo', nombre: 'Nuevo evento', ruta: 'EventoNuevo', tono: 'primaria' }, requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Eventos' }] } },
            { path: '/organizador/eventos/nuevo', name: 'EventoNuevo', component: () => import('../Views/organizador/EventoWizard/PasoDatos.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Eventos', to: '/organizador/eventos' }, { label: 'Nuevo evento' }] } },
            { path: '/organizador/eventos/:id/editar', name: 'EventoEditar', component: () => import('../Views/organizador/EventoWizard/PasoDatos.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Eventos', to: '/organizador/eventos' }, { label: 'Editar evento' }] } },
            { path: '/organizador/eventos/:id/zonas', name: 'EventoZonas', component: () => import('../Views/organizador/EventoWizard/PasoZonasTarifas.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Eventos', to: '/organizador/eventos' }, { label: 'Zonas y tarifas' }] } },
            { path: '/organizador/eventos/:id/publicacion', name: 'EventoPublicacion', component: () => import('../Views/organizador/EventoWizard/PasoPublicacion.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Eventos', to: '/organizador/eventos' }, { label: 'Publicación' }] } },
            { path: '/organizador/eventos/:id/publicado', name: 'EventoPublicado', component: () => import('../Views/organizador/EventoWizard/EventoPublicado.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Eventos', to: '/organizador/eventos' }, { label: 'Publicado' }] } },
            { path: '/organizador/eventos/:id/ventas', name: 'OrganizadorVentasEvento', component: () => import('../Views/organizador/VentasEvento.vue'), meta: { tituloMovil: 'Ventas del evento', requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Eventos', to: '/organizador/eventos' }, { label: 'Ventas' }] } },
            { path: '/organizador/taquillas', name: 'OrganizadorTaquillas', component: () => import('../Views/organizador/Taquillas.vue'), meta: { accionMovil: { etiqueta: 'Corte', nombre: 'Corte de caja', ruta: 'OrganizadorCorteCaja', tono: 'secundaria', roles: ['organizador'] }, requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Taquillas' }] } },
            // RF-31 / RN-29: el efectivo de taquilla es del recinto; el administrador no accede (tampoco por URL).
            { path: '/organizador/corte-caja', name: 'OrganizadorCorteCaja', component: () => import('../Views/organizador/CorteCaja.vue'), meta: { requiresAuth: true, roles: ['organizador'], area: 'organizador', migas: [{ label: 'Taquillas', to: '/organizador/taquillas' }, { label: 'Corte de caja' }] } },
            { path: '/organizador/personal-acceso', name: 'OrganizadorPersonalAcceso', component: () => import('../Views/organizador/PersonalAcceso.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Personal de puerta' }] } },
        ],
    },
    {
        path: '/__layout/sitio',
        redirect: '/',
        component: () => import('../Layouts/OperacionSitioLayout.vue'),
        meta: { layout: 'sitio' },
        children: [
            // RN-09/RF-10 y R-02: el cajero vende; la puerta la atiende el personal de acceso (el organizador y el admin, ambas).
            { path: '/pos', name: 'POSTaquilla', component: () => import('../Views/pos/Selector.vue'), meta: { tituloMovil: 'Taquilla', requiresAuth: true, roles: ['vendedor', 'organizador', 'admin'], titulo: 'Punto de venta' } },
            // RF-30: resumen de solo lectura del propio cajero.
            { path: '/pos/mis-ventas', name: 'POSMisVentas', component: () => import('../Views/pos/MisVentas.vue'), meta: { tituloMovil: 'Mis ventas', requiresAuth: true, roles: ['vendedor'], titulo: 'Mis ventas de hoy' } },
            { path: '/pos/evento/:id', name: 'POSVenta', component: () => import('../Views/pos/Venta.vue'), meta: { tituloMovil: 'Venta', sinBarra: true, requiresAuth: true, roles: ['vendedor', 'organizador', 'admin'], titulo: 'Venta en taquilla' } },
            { path: '/puerta', name: 'ControlAcceso', component: () => import('../Views/puerta/Escaner.vue'), meta: { tituloMovil: 'Escáner QR', requiresAuth: true, roles: ['acceso', 'organizador', 'admin'], titulo: 'Control de acceso' } },
        ],
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior: (to, from, guardada) => guardada ?? { top: 0 },
});

/**
 * Decide si se puede entrar a `to`. Función pura (sin estado global) para poder probarla por rol.
 * @returns {true | {name:string, query:object} | {path:string}}
 */
export function resolverAcceso(to, { autenticado, rol }) {
    const requiereSesion = to.matched.some((r) => r.meta.requiresAuth);
    const soloInvitados = to.matched.some((r) => r.meta.guestOnly);
    const roles = to.meta.roles;

    if (requiereSesion && !autenticado) return { name: 'Login', query: { redirect: to.fullPath } };
    if (soloInvitados && autenticado) return { path: homeParaRol(rol) };
    // Quien no tiene permiso vuelve a SU herramienta de trabajo (no a una pantalla que tampoco puede ver).
    if (autenticado && roles && !roles.includes(rol)) return { path: homeParaRol(rol) };

    return true;
}

router.beforeEach(async (to) => {
    const { isAuthenticated, userRole, fetchUser, loading } = useAuth();

    if (loading.value) {
        await fetchUser();
    }

    return resolverAcceso(to, { autenticado: isAuthenticated.value, rol: userRole.value });
});

export default router;
