import { createRouter, createWebHistory } from 'vue-router';
import { useAuth } from '../composables/useAuth';
import { homeParaRol } from '../config/navConfig';

/*
 * Rutas anidadas por LAYOUT (plan 17, §4 capa 4). Cada layout es un registro padre sin ruta propia ('' + hijos
 * con ruta absoluta); todo se carga bajo demanda con import().
 *   public · checkout · onboarding · backoffice · sitio
 * `meta` que entiende la app:
 *   requiresAuth / guestOnly / roles   → guardia (resolverAcceso)
 *   area, migas                        → BackofficeLayout (menú y migas)
 *   titulo                             → OperacionSitioLayout
 *   paso / temporizador                → CheckoutLayout
 *   pasoSolicitud                      → OnboardingB2BLayout
 * Las pantallas que aún no se migran (Fase 4) usan EnConstruccion dentro de su layout definitivo.
 */
const Pendiente = () => import('../Views/EnConstruccion.vue');
const Organizador = () => import('../Views/Organizador.vue');

const SOLO_CLIENTES_Y_ORGANIZADORES = ['cliente', 'organizador'];
const STAFF_ORGANIZADOR = ['organizador', 'admin'];

const routes = [
    {
        path: '',
        component: () => import('../Layouts/PublicLayout.vue'),
        meta: { layout: 'public' },
        children: [
            { path: '/', name: 'Home', component: () => import('../Views/Home.vue') },
            { path: '/evento/:id', name: 'EventoLanding', component: () => import('../Views/EventoLanding.vue') },
            { path: '/login', name: 'Login', component: () => import('../Views/Login.vue'), meta: { guestOnly: true } },
            { path: '/registro', name: 'Register', component: () => import('../Views/Register.vue'), meta: { guestOnly: true } },
            { path: '/registro-organizador', name: 'RegisterOrganizador', component: () => import('../Views/RegisterOrganizadorView.vue'), meta: { guestOnly: true } },
            { path: '/verificar-codigo', name: 'VerificarCodigo', component: () => import('../Views/VerifyCode.vue'), meta: { guestOnly: true } },
            { path: '/forgot-password', name: 'forgot-password', component: () => import('../Views/ForgotPasswordView.vue'), meta: { guestOnly: true } },
            { path: '/reset-password', name: 'reset-password', component: () => import('../Views/ResetPasswordView.vue'), meta: { guestOnly: true } },
            { path: '/perfil', name: 'Perfil', component: () => import('../Views/Perfil.vue'), meta: { requiresAuth: true } },
            { path: '/mis-boletos', name: 'MisBoletos', component: () => import('../Views/MisBoletos.vue'), meta: { requiresAuth: true } },
            { path: '/:pathMatch(.*)*', name: 'NotFound', component: () => import('../Views/NotFound.vue') },
        ],
    },
    {
        path: '',
        component: () => import('../Layouts/CheckoutLayout.vue'),
        meta: { layout: 'checkout' },
        children: [
            { path: '/checkout/:id', name: 'EventoCheckout', component: () => import('../Views/EventoCheckout.vue'), meta: { paso: 'pago' } },
            { path: '/confirmacion/:ordenId', name: 'ConfirmacionCompra', component: () => import('../Views/ConfirmacionCompra.vue'), meta: { requiresAuth: true, paso: 'confirmacion' } },
            { path: '/ficha-oxxo/:ordenId', name: 'FichaOxxo', component: () => import('../Views/FichaOxxo.vue'), meta: { requiresAuth: true, paso: 'pago' } },
        ],
    },
    {
        path: '',
        component: () => import('../Layouts/OnboardingB2BLayout.vue'),
        meta: { layout: 'onboarding' },
        children: [
            { path: '/solicitud/nueva', name: 'SolicitudNueva', component: Pendiente, meta: { requiresAuth: true, roles: SOLO_CLIENTES_Y_ORGANIZADORES, pasoSolicitud: 'datos' } },
            { path: '/mis-solicitudes', name: 'MisSolicitudes', component: Pendiente, meta: { requiresAuth: true, roles: SOLO_CLIENTES_Y_ORGANIZADORES } },
            { path: '/mis-solicitudes/:id', name: 'MiSolicitud', component: Pendiente, meta: { requiresAuth: true, roles: SOLO_CLIENTES_Y_ORGANIZADORES } },
        ],
    },
    {
        path: '',
        component: () => import('../Layouts/BackofficeLayout.vue'),
        meta: { layout: 'backoffice' },
        children: [
            // — Administración —
            { path: '/admin/solicitudes', name: 'AdminSolicitudes', component: Pendiente, meta: { requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Administración' }, { label: 'Solicitudes' }] } },
            { path: '/admin/solicitudes/:id', name: 'AdminSolicitud', component: Pendiente, meta: { requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Solicitudes', to: '/admin/solicitudes' }, { label: 'Expediente' }] } },
            { path: '/admin/usuarios', name: 'AdminUsuarios', component: () => import('../Views/AdminUsuarios.vue'), meta: { requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Administración' }, { label: 'Usuarios' }] } },
            { path: '/admin/auditoria', name: 'AdminAuditoria', component: Pendiente, meta: { requiresAuth: true, roles: ['admin'], area: 'admin', migas: [{ label: 'Administración' }, { label: 'Bitácora de auditoría' }] } },
            // — Organizador —
            { path: '/organizador', redirect: '/organizador/dashboard' },
            { path: '/organizador/dashboard', name: 'DashboardOrganizador', component: () => import('../Views/DashboardOrganizador.vue'), meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Dashboard' }] } },
            { path: '/organizador/recintos', name: 'OrganizadorRecintos', component: Organizador, props: { tabInicial: 'recintos' }, meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Mis recintos' }] } },
            { path: '/organizador/eventos', name: 'OrganizadorEventos', component: Organizador, props: { tabInicial: 'eventos' }, meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Eventos' }] } },
            { path: '/organizador/taquillas', name: 'OrganizadorTaquillas', component: Organizador, props: { tabInicial: 'taquillas' }, meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Taquillas' }] } },
            { path: '/organizador/personal-acceso', name: 'OrganizadorPersonalAcceso', component: Pendiente, meta: { requiresAuth: true, roles: STAFF_ORGANIZADOR, area: 'organizador', migas: [{ label: 'Organizador' }, { label: 'Personal de puerta' }] } },
        ],
    },
    {
        path: '',
        component: () => import('../Layouts/OperacionSitioLayout.vue'),
        meta: { layout: 'sitio' },
        children: [
            // RN-09/RF-10 y R-02: el cajero vende; la puerta la atiende el personal de acceso (el organizador y el admin, ambas).
            { path: '/pos', name: 'POSTaquilla', component: () => import('../Views/POSTaquilla.vue'), meta: { requiresAuth: true, roles: ['vendedor', 'organizador', 'admin'], titulo: 'Punto de venta' } },
            { path: '/puerta', name: 'ControlAcceso', component: () => import('../Views/ControlAcceso.vue'), meta: { requiresAuth: true, roles: ['acceso', 'organizador', 'admin'], titulo: 'Control de acceso' } },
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
