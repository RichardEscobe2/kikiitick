import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h, ref } from 'vue';
import { RouterView, createMemoryHistory, createRouter } from 'vue-router';

const api = { get: vi.fn(), put: vi.fn(), patch: vi.fn(), post: vi.fn() };
const axios = vi.hoisted(() => ({ get: vi.fn() }));
const logout = vi.fn();
const user = ref({ id: 1, nombre: 'Rodrigo Sánchez', correo: 'r@e.com', telefono: '' });
const fetchUser = vi.fn().mockResolvedValue();
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useAuth', () => ({ axios, useAuth: () => ({ user, logout, fetchUser }) }));

import Perfil from '../Perfil.vue';
import { useSolicitudWizard } from '../../composables/useSolicitudWizard';
import { rutasPerfil, seccionesPerfil } from '../../config/perfil';

const CATALOGO = { regimenes_fiscales: [{ clave: '605', descripcion: 'Sueldos y Salarios' }, { clave: '626', descripcion: 'RESICO' }], usos_cfdi: [{ clave: 'G03', descripcion: 'Gastos en general' }] };
const err = (status, message, errores = {}) => Object.assign(new Error(message), { status, errores });

const FISCALES = { rfc: 'XAXX010101000', razon_social: 'Rodrigo S', regimen_fiscal: '605', codigo_postal: '06000', uso_cfdi: 'G03', correo_facturacion: null };
let montado = null;
let router = null;

const respuestas = ({ datos = { data: null }, expediente = { data: null }, ordenes = [] } = {}) => (url) => Promise.resolve({
    '/api/catalogos': CATALOGO, '/api/mis-boletos': ordenes, '/api/perfil/datos-fiscales': datos,
    '/api/perfil/expediente': expediente, '/api/perfil/seguridad': { contrasena_disponible: true },
}[url]);

async function montar(opciones = {}, ruta = '/perfil') {
    if (!api.get.getMockImplementation() || opciones !== null) api.get.mockImplementation(respuestas(opciones ?? {}));
    router = createRouter({ history: createMemoryHistory(), routes: rutasPerfil(Perfil).concat({ path: '/:resto(.*)*', component: { render: () => null } }) });
    router.push(ruta);
    await router.isReady();
    montado = mount({ render: () => h(RouterView) }, { attachTo: document.body, global: { plugins: [router], stubs: { RouterView: false, RouterLink: false } } });
    await flushPromises();

    return montado;
}
/** Elige una sección desde el menú (fila en móvil, panel lateral en escritorio). */
const abrir = async (w, slug) => {
    await w.find(`[data-testid="opcion-${slug}"]`).trigger('click');
    await flushPromises();

    return w.find(`[data-seccion="${slug}"]`);
};
const subtitulo = (w, opcion) => w.find(`[data-testid="opcion-${opcion}"] [data-testid="subtitulo-opcion"]`).text();
const opciones = (w, dentro = '') => w.findAll(`${dentro} [data-testid="titulo-opcion"]`).map((o) => o.text());
const insignias = (w) => w.findAll('[data-testid="insignias-seccion"] span').map((i) => i.text());
const llenarFiscal = async (d) => {
    await d.find('input.uppercase').setValue('xaxx010101000');
    await d.find('input[maxlength="255"]').setValue('Rodrigo Sánchez Gómez');
    await d.findAll('select')[0].setValue('605');
    await d.find('input[maxlength="5"]').setValue('06000');
    await d.findAll('select')[1].setValue('G03');
};

const preparar = (movil) => {
    vi.clearAllMocks();
    api.get.mockReset();
    user.value = { id: 1, nombre: 'Rodrigo Sánchez', correo: 'r@e.com', telefono: '', rol: 'cliente' };
    if (movil) window.matchMedia = vi.fn(() => ({ matches: true }));
};
const limpiar = () => { montado?.unmount(); montado = null; document.body.innerHTML = ''; delete window.matchMedia; };

const ROLES = [
    // rol, etiqueta, secciones, accesos, métricas
    ['cliente', 'Cliente', ['datos', 'seguridad', 'fiscales', 'compras'], ['Solicitar ser organizador', 'Mis solicitudes'], ['boletos', 'compras', 'fiscales']],
    ['organizador', 'Organizador', ['datos', 'seguridad', 'fiscales', 'expediente'], ['Corte de caja', 'Taquilla POS', 'Control de acceso', 'Mis boletos', 'Mis solicitudes'], ['boletos', 'fiscales', 'expediente']],
    ['vendedor', 'Cajero', ['datos', 'seguridad'], ['Mi caja'], ['caja', 'telefono']],
    ['acceso', 'Personal de puerta', ['datos', 'seguridad'], ['Control de acceso'], ['escaner', 'telefono']],
    ['admin', 'Administrador', ['datos', 'seguridad'], ['Explorar cartelera'], ['solicitudes', 'telefono']],
];
const SLUGS = ['datos', 'seguridad', 'fiscales', 'expediente', 'compras', 'solicitar-organizador', 'mis-solicitudes'];
const presentes = (w) => SLUGS.filter((s) => w.find(`[data-testid="opcion-${s}"]`).exists());

describe('Perfil en móvil: cuenta y sub-pantallas', () => {
    beforeEach(() => preparar(true));
    afterEach(limpiar);

    it.each(ROLES)('rol %s: hero, métricas, filas y accesos, sin formularios', async (rol, etiqueta, secciones, accesos, metricas) => {
        user.value = { ...user.value, rol };
        const w = await montar();
        expect(w.findAll('form, input, select')).toHaveLength(0);
        expect(w.find('[data-testid="menu-lateral"]').exists()).toBe(false);
        expect(w.find('[data-testid="iniciales"]').text()).toBe('RS');
        expect(w.find('[data-testid="rol"]').text()).toBe(etiqueta);
        expect(presentes(w)).toEqual(secciones);
        expect(w.findAll('[data-metrica]').map((m) => m.attributes('data-metrica'))).toEqual(metricas);
        expect(opciones(w, '[data-testid="mas-opciones"]')).toEqual(accesos);
        if (secciones.length === 2) expect(api.get).not.toHaveBeenCalled();
    });

    it('las métricas muestran datos reales y llevan a su sección', async () => {
        const w = await montar({ datos: { data: FISCALES } });
        const valor = (m) => w.find(`[data-metrica="${m}"] [data-testid="valor-metrica"]`).text();
        expect([valor('boletos'), valor('compras'), valor('fiscales')]).toEqual(['0 activos', '0 órdenes', 'Listo']);
        await w.find('[data-metrica="fiscales"]').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/perfil/fiscales');
    });

    it('si una consulta falla no inventa el dato', async () => {
        api.get.mockRejectedValue(new Error('x'));
        const w = await montar(null);
        expect(w.find('[data-metrica="fiscales"] [data-testid="valor-metrica"]').text()).toBe('—');
        expect(subtitulo(w, 'fiscales')).toBe('No se pudo consultar');
    });

    it('los subtítulos dicen el estado real', async () => {
        user.value = { ...user.value, rol: 'organizador', telefono: '5512345678', telefono_verificado_at: '2026-11-01' };
        const w = await montar({ datos: { data: FISCALES }, expediente: { data: { cambios: [{ id: 1, estatus: 'en_revision' }], documentos: [], fiscales: {} } } });
        expect(subtitulo(w, 'datos')).toBe('Rodrigo Sánchez · Teléfono verificado ✓');
        expect(subtitulo(w, 'fiscales')).toBe('RFC XAXX010101000');
        expect(subtitulo(w, 'expediente')).toBe('En revisión');
    });

    it('cada opción abre una sub-pantalla que oculta el menú, sin modales ni hojas', async () => {
        const w = await montar();
        const s = await abrir(w, 'seguridad');
        expect(router.currentRoute.value.path).toBe('/perfil/seguridad');
        expect(router.currentRoute.value.meta).toMatchObject({ sinBarra: true, tituloMovil: 'Contraseña' });
        expect(s.attributes('data-testid')).toBe('sub-pantalla');
        expect(w.find('[data-testid="perfil-raiz"]').exists()).toBe(false);
        expect(document.querySelector('[role="dialog"]')).toBeNull();
        expect(s.find('[data-testid="enviar-otp"]').exists()).toBe(true);
        router.back();
        await flushPromises();
        await new Promise((r) => setTimeout(r, 0));
        expect(w.find('[data-testid="perfil-raiz"]').exists()).toBe(true);
    });

    it('una sección ajena al rol no se pinta', async () => {
        user.value = { ...user.value, rol: 'vendedor' };
        const w = await montar({}, '/perfil/fiscales');
        expect(w.find('[data-testid="sub-pantalla"]').exists()).toBe(false);
        expect(w.find('[data-testid="perfil-raiz"]').exists()).toBe(true);
    });
});

describe('Perfil en escritorio: maestro-detalle', () => {
    beforeEach(() => preparar(false));
    afterEach(limpiar);

    it.each(ROLES)('rol %s: menú lateral y datos personales a la derecha', async (rol, etiqueta, secciones, accesos) => {
        user.value = { ...user.value, rol };
        const w = await montar();
        expect(w.find('[data-testid="rol"]').text()).toBe(etiqueta);
        // El cliente tiene el alta y sus solicitudes como pestañas del panel, no como accesos.
        expect(presentes(w)).toEqual(rol === 'cliente' ? [...secciones, 'solicitar-organizador', 'mis-solicitudes'] : secciones);
        expect(opciones(w, '[data-testid="mas-opciones"]')).toEqual(rol === 'cliente' ? [] : accesos);
        expect(w.find('[data-testid="panel-seccion"]').attributes('data-seccion')).toBe('datos');
        expect(w.findAll('[data-testid="panel-seccion"] form')).toHaveLength(1);
        expect(w.find('[data-testid="opcion-datos"]').attributes('aria-current')).toBe('page');
        await w.find('[data-testid="cerrar-sesion"]').trigger('click');
        expect(logout).toHaveBeenCalled();
    });

    it('elegir una sección cambia el panel derecho y el indicador, sin modales', async () => {
        const w = await montar({ datos: { data: FISCALES } });
        await abrir(w, 'fiscales');
        expect(w.findAll('[data-testid="panel-seccion"]')).toHaveLength(1);
        expect(w.find('[data-testid="menu-lateral"]').exists()).toBe(true);
        expect(w.find('[data-testid="opcion-fiscales"]').attributes('aria-current')).toBe('page');
        expect(w.find('[data-testid="opcion-datos"]').attributes('aria-current')).toBeUndefined();
        expect(w.findAll('[data-testid="indicador-activo"]')).toHaveLength(1);
        expect(insignias(w)).toEqual(['RFC configurado']);
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('guarda datos personales por PATCH, refresca al usuario compartido y confirma', async () => {
        api.patch.mockResolvedValue({});
        const d = await abrir(await montar(), 'datos');
        await d.find('input[type="tel"]').setValue('5512345678');
        await d.find('form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith('/api/user/perfil', { nombre: 'Rodrigo Sánchez', telefono: '+525512345678' }, { silencioso: true });
        expect(fetchUser).toHaveBeenCalled();
        expect(d.text()).toContain('Datos personales actualizados.');
    });

    it('valida nombre y teléfono antes de enviar', async () => {
        const d = await abrir(await montar(), 'datos');
        await d.find('input[type="tel"]').setValue('123');
        await d.find('form').trigger('submit');
        expect(api.patch).not.toHaveBeenCalled();
        expect(d.text()).toContain('exactamente 10 dígitos');
    });

    it('precarga los datos fiscales guardados y el catálogo', async () => {
        const d = await abrir(await montar({ datos: { data: FISCALES } }), 'fiscales');
        expect(d.find('input.uppercase').element.value).toBe('XAXX010101000');
        expect(d.findAll('select')[0].element.value).toBe('605');
        expect(d.findAll('option').map((o) => o.text())).toContain('605 · Sueldos y Salarios');
        expect(d.text()).toContain('Actualizar datos fiscales');
        expect(d.text()).toContain('no se emite automáticamente');
        expect(d.text()).not.toMatch(/69-B|lista negra|inmediat|timbrad|validad[oa] (ante|por) el sat/i);
    });

    it('los datos fiscales se validan en el cliente', async () => {
        const d = await abrir(await montar(), 'fiscales');
        await d.find('form').trigger('submit');
        expect(api.put).not.toHaveBeenCalled();
        for (const m of ['formato oficial', 'razón social', 'régimen', 'código postal', 'uso de CFDI']) expect(d.text().toLowerCase()).toContain(m.toLowerCase());
    });

    it('envía los datos fiscales, actualiza la insignia y el éxito se borra al editar', async () => {
        api.put.mockResolvedValue({});
        const w = await montar();
        const d = await abrir(w, 'fiscales');
        await llenarFiscal(d);
        await d.find('form').trigger('submit');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/perfil/datos-fiscales', expect.objectContaining({ rfc: 'XAXX010101000', regimen_fiscal: '605', codigo_postal: '06000', uso_cfdi: 'G03', correo_facturacion: null }), { silencioso: true });
        expect(d.text()).toContain('Datos fiscales guardados.');
        expect(insignias(w)).toEqual(['RFC configurado']);
        await d.find('input[type="email"]').setValue('otro@gmail.com');
        expect(d.text()).not.toContain('Datos fiscales guardados.');
    });

    it('un correo de facturación sin dominio se rechaza', async () => {
        const d = await abrir(await montar(), 'fiscales');
        await llenarFiscal(d);
        await d.find('input[type="email"]').setValue('a@gmail');
        await d.find('form').trigger('submit');
        expect(api.put).not.toHaveBeenCalled();
        expect(d.text()).toContain('Ingresa un correo completo, por ejemplo nombre@dominio.com.');
    });

    it('los errores 422 del servidor caen en su campo', async () => {
        api.put.mockRejectedValue(err(422, 'x', { rfc: ['El RFC no es válido en el servidor.'] }));
        const d = await abrir(await montar(), 'fiscales');
        await llenarFiscal(d);
        await d.find('form').trigger('submit');
        await flushPromises();
        expect(d.text()).toContain('El RFC no es válido en el servidor.');
    });
});

describe.each([['móvil', true, 'sub-pantalla'], ['escritorio', false, 'panel-seccion']])('Secciones por enlace directo (%s)', (_, movil, contenedor) => {
    beforeEach(() => preparar(movil));
    afterEach(limpiar);

    it.each([
        ['datos', 'cliente', '[data-testid="form-personal"]'],
        ['seguridad', 'vendedor', '[data-testid="enviar-otp"]'],
        ['fiscales', 'cliente', '[data-testid="form-fiscal"]'],
        ['expediente', 'organizador', '[data-testid="expediente"]'],
        ['compras', 'cliente', '[data-testid="resumen-compras"]'],
    ])('/perfil/%s pinta solo esa sección', async (slug, rol, selector) => {
        user.value = { ...user.value, rol };
        const w = await montar({}, `/perfil/${slug}`);
        const s = w.find(`[data-testid="${contenedor}"]`);
        expect(s.attributes('data-seccion')).toBe(slug);
        expect(s.find(selector).exists()).toBe(true);
        expect(w.findAll('[data-seccion]')).toHaveLength(1);
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('el cambio de contraseña conserva los 2 pasos con OTP', async () => {
        api.post.mockResolvedValue({ message: 'Te enviamos un código a tu correo.', reenviar_en: 60 });
        const w = await montar({}, '/perfil/seguridad');
        await w.find('[data-testid="enviar-otp"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/perfil/codigo', { proposito: 'contrasena' }, { silencioso: true });
        expect(w.find('[data-testid="codigo-otp"]').attributes('maxlength')).toBe('6');
        expect(w.find('[data-testid="acciones-formulario"] button[type="submit"]').text()).toBe('Actualizar contraseña');
    });
});

describe('Perfil: insignias de estado en escritorio', () => {
    beforeEach(() => preparar(false));
    afterEach(limpiar);

    it.each([
        [[], 'Expediente aprobado'],
        [[{ id: 1, estatus: 'en_revision' }], 'Expediente en revisión'],
    ])('expediente: el estado se dice una sola vez, en su tarjeta de cabecera', async (cambios, texto) => {
        user.value = { ...user.value, rol: 'organizador' };
        const w = await montar({ expediente: { data: { cambios, documentos: [], fiscales: {} } } }, '/perfil/expediente');
        expect(insignias(w)).toEqual([]);
        expect(w.find('[data-testid="estado-expediente"]').text()).toContain(texto);
    });

    it('datos personales y seguridad', async () => {
        const w = await montar();
        expect(insignias(w)).toEqual(['Correo sin verificar', 'Falta teléfono']);
        await abrir(w, 'seguridad');
        expect(insignias(w)).toEqual(['Código OTP obligatorio']);
    });
});

describe('Rutas de «Mi perfil»', () => {
    const rutas = rutasPerfil({});

    it('las sub-pantallas ocultan la barra inferior y titulan la barra superior; la raíz no', () => {
        expect(rutas[0].meta.sinBarra).toBeUndefined();
        expect(rutas.slice(1).filter((r) => !r.meta.enPerfil).every((r) => r.meta.sinBarra && r.meta.requiresAuth && r.meta.tituloMovil)).toBe(true);
    });

    it('las secciones restringidas declaran sus roles para la guardia', () => {
        const roles = Object.fromEntries(rutas.slice(1).filter((r) => !r.meta.enPerfil).map((r) => [r.meta.seccion, r.meta.roles]));
        expect(roles).toEqual({ datos: undefined, seguridad: undefined, fiscales: ['cliente', 'organizador'], expediente: ['organizador'], compras: ['cliente'] });
    });

    it('las pantallas de solicitudes dentro del perfil son solo del cliente y conocen su pantalla independiente', () => {
        const dentro = rutas.filter((r) => r.meta.enPerfil);
        expect(dentro.map((r) => [r.path, r.meta.independiente])).toEqual([
            ['/perfil/solicitar-organizador', '/solicitud/nueva'], ['/perfil/solicitar-organizador/recintos', '/solicitud/nueva/recintos'],
            ['/perfil/mis-solicitudes', '/mis-solicitudes'], ['/perfil/mis-solicitudes/:id', '/mis-solicitudes/:id'],
        ]);
        expect(dentro.every((r) => r.meta.requiresAuth && r.meta.roles.join() === 'cliente')).toBe(true);
        expect(seccionesPerfil('cliente').some((s) => s.slug === 'mis-solicitudes')).toBe(false);
        expect(seccionesPerfil('organizador', { escritorio: true }).some((s) => s.slug === 'mis-solicitudes')).toBe(false);
    });

    it('un rol desconocido ve las secciones del cliente', () => {
        expect(seccionesPerfil('otro').map((s) => s.slug)).toEqual(seccionesPerfil('cliente').map((s) => s.slug));
    });
});

const SOLICITUD = { id: 7, estatus: 'pendiente_cotizacion', tipo_solicitud: 'alta_organizador', created_at: '2030-01-01T10:00:00Z', recintos: [{ id: 1, nombre: 'Arena Norte' }], documentos: [], sla: { horas_limite: 48, vence_en: '2099-01-03T10:00:00Z', vencido: false } };

describe('Perfil en escritorio: alta de organizador y solicitudes en el panel derecho', () => {
    let lista = [];
    let abierta = null;
    beforeEach(() => {
        preparar(false);
        lista = []; abierta = null;
        axios.get.mockImplementation(async () => ({ data: { data: abierta } }));
        useSolicitudWizard().reiniciar();
        api.get.mockImplementation((url) => {
            if (url === '/api/solicitudes-organizador') return Promise.resolve(lista);
            if (url === '/api/solicitudes-organizador/7') return Promise.resolve(SOLICITUD);
            if (url.startsWith('/api/solicitudes-organizador/7/')) return Promise.resolve([]);

            return respuestas()(url);
        });
    });
    afterEach(limpiar);

    const conservaElPanel = (w, activa) => {
        expect(w.find('[data-testid="menu-lateral"]').exists()).toBe(true);
        expect(w.find(`[data-testid="opcion-${activa}"]`).attributes('aria-current')).toBe('page');
        expect(w.findAll('[data-testid="indicador-activo"]')).toHaveLength(1);
        expect(w.findAll('[data-testid="panel-seccion"]')).toHaveLength(1);
    };
    const paso = (w) => w.find('[data-testid="avance-solicitud"] [aria-current="step"]').text();
    const montarAqui = (ruta = '/perfil') => montar(null, ruta);

    it('«Solicitar ser organizador» abre el asistente en el panel con sus 3 pasos y un solo encabezado', async () => {
        const w = await montarAqui();
        await abrir(w, 'solicitar-organizador');
        expect(router.currentRoute.value.path).toBe('/perfil/solicitar-organizador');
        conservaElPanel(w, 'solicitar-organizador');
        expect(w.findAll('[data-testid="avance-solicitud"] li')).toHaveLength(3);
        expect(paso(w)).toContain('Datos fiscales');
        expect(w.find('[data-testid="panel-seccion"] form').text()).toContain('Continuar a recintos');
        expect(w.findAll('h1')).toHaveLength(1);
        expect(w.find('[data-testid="panel-seccion"]').text()).not.toContain('Datos fiscales de tu empresa');
    });

    it('avanza a recintos sin salir del panel y puede volver', async () => {
        const w = await montarAqui('/perfil/solicitar-organizador');
        Object.assign(useSolicitudWizard().estado.datos, { razon_social: 'Eventos SA', rfc: 'EVE010101AB1', regimen_fiscal: '605', domicilio_fiscal: 'Calle 1', codigo_postal_fiscal: '06000', representante_legal: 'Ana Lopez', telefono_contacto: '5512345678', correo_facturacion: 'f@e.com' });
        await w.find('[data-testid="panel-seccion"] form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/perfil/solicitar-organizador/recintos');
        conservaElPanel(w, 'solicitar-organizador');
        expect(paso(w)).toContain('Recintos y planos');
        await w.find('a[href="/perfil/solicitar-organizador"].btn-secondary').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/perfil/solicitar-organizador');
    });

    it('«Mis solicitudes» lista en el panel y «Nueva solicitud» cambia al asistente ahí mismo', async () => {
        const w = await montarAqui();
        await abrir(w, 'mis-solicitudes');
        conservaElPanel(w, 'mis-solicitudes');
        expect(w.find('[data-testid="avance-solicitud"]').exists()).toBe(false);
        expect(w.text()).toContain('Aún no has enviado solicitudes');
        await w.find('[data-testid="nueva-solicitud"]').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/perfil/solicitar-organizador');
        conservaElPanel(w, 'solicitar-organizador');
    });

    it('abre el detalle dentro del panel y regresa a la lista', async () => {
        lista = [SOLICITUD];
        const w = await montarAqui('/perfil/mis-solicitudes');
        await w.find('[data-testid="solicitud"]').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/perfil/mis-solicitudes/7');
        conservaElPanel(w, 'mis-solicitudes');
        expect(w.find('#t-seccion').text()).toBe('Solicitud #7');
        expect(paso(w)).toContain('Cotización y contrato');
        expect(w.find('[data-testid="panel-pendiente"]').exists()).toBe(true);
        expect(w.find('[data-testid="volver-inicio"]').exists()).toBe(false);
        await w.find('[data-testid="volver-lista"]').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/perfil/mis-solicitudes');
        expect(w.find('[data-testid="solicitud"]').exists()).toBe(true);
    });

    it('con una solicitud abierta, el alta muestra esa solicitud en la pestaña «Mis solicitudes»', async () => {
        abierta = { id: 7, estatus: 'pendiente_cotizacion' };
        const w = await montarAqui();
        await abrir(w, 'solicitar-organizador');
        expect(router.currentRoute.value.fullPath).toBe('/perfil/mis-solicitudes/7?aviso=en-proceso');
        conservaElPanel(w, 'mis-solicitudes');
        expect(w.find('[data-testid="aviso-en-proceso"]').exists()).toBe(true);
    });
});

describe('Perfil en móvil: las solicitudes siguen en sus pantallas', () => {
    beforeEach(() => { preparar(true); axios.get.mockResolvedValue({ data: { data: null } }); });
    afterEach(limpiar);

    it.each([
        ['/perfil/solicitar-organizador', '/solicitud/nueva'],
        ['/perfil/mis-solicitudes', '/mis-solicitudes'],
        ['/perfil/mis-solicitudes/7?aviso=en-proceso', '/mis-solicitudes/7?aviso=en-proceso'],
    ])('%s lleva a %s', async (ruta, destino) => {
        await montar({}, ruta);
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe(destino);
    });

    it('las filas de la cuenta apuntan a las rutas de siempre', async () => {
        const w = await montar();
        expect(w.findAll('[data-testid="mas-opciones"] a').map((a) => a.attributes('href'))).toEqual(['/solicitud/nueva', '/mis-solicitudes']);
        expect(presentes(w)).toEqual(['datos', 'seguridad', 'fiscales', 'compras']);
    });
});
