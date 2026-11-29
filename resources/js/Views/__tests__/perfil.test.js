import { DOMWrapper, RouterLinkStub, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), put: vi.fn(), patch: vi.fn(), post: vi.fn() };
const logout = vi.fn();
const user = ref({ id: 1, nombre: 'Rodrigo Sánchez', correo: 'r@e.com', telefono: '' });
const fetchUser = vi.fn().mockResolvedValue();
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ user, logout, fetchUser }) }));

import Perfil from '../Perfil.vue';

const CATALOGO = { regimenes_fiscales: [{ clave: '605', descripcion: 'Sueldos y Salarios' }, { clave: '626', descripcion: 'RESICO' }], usos_cfdi: [{ clave: 'G03', descripcion: 'Gastos en general' }] };
const err = (status, message, errores = {}) => Object.assign(new Error(message), { status, errores });

const FISCALES = { rfc: 'XAXX010101000', razon_social: 'Rodrigo S', regimen_fiscal: '605', codigo_postal: '06000', uso_cfdi: 'G03', correo_facturacion: null };
let montado = null;

async function montar({ datos = { data: null }, expediente = { data: null } } = {}) {
    api.get.mockImplementation(async (url) => ({
        '/api/catalogos': CATALOGO, '/api/mis-boletos': [], '/api/perfil/datos-fiscales': datos,
        '/api/perfil/expediente': expediente, '/api/perfil/seguridad': { contrasena_disponible: true },
    })[url]);
    montado = mount(Perfil, { attachTo: document.body, global: { stubs: { RouterLink: RouterLinkStub } } });
    await flushPromises();

    return montado;
}
const hoja = () => new DOMWrapper(document.querySelector('[role="dialog"]'));
const abrir = async (w, opcion) => {
    await w.find(`[data-testid="opcion-${opcion}"]`).trigger('click');
    await flushPromises();

    return hoja();
};
const subtitulo = (w, opcion) => w.find(`[data-testid="opcion-${opcion}"] [data-testid="subtitulo-opcion"]`).text();
const opciones = (w) => w.findAll('[data-testid="titulo-opcion"]').map((o) => o.text());
const llenarFiscal = async (d) => {
    await d.find('input.uppercase').setValue('xaxx010101000');
    await d.find('input[maxlength="255"]').setValue('Rodrigo Sánchez Gómez');
    await d.findAll('select')[0].setValue('605');
    await d.find('input[maxlength="5"]').setValue('06000');
    await d.findAll('select')[1].setValue('G03');
};

describe.each([['escritorio', false], ['móvil', true]])('Perfil como ajustes (%s)', (_, movil) => {
    beforeEach(() => {
        vi.clearAllMocks();
        user.value = { id: 1, nombre: 'Rodrigo Sánchez', correo: 'r@e.com', telefono: '', rol: 'cliente' };
        if (movil) window.matchMedia = vi.fn(() => ({ matches: true }));
    });
    afterEach(() => { montado?.unmount(); montado = null; document.body.innerHTML = ''; delete window.matchMedia; });

    it('abre sin ningún formulario: identidad, opciones agrupadas y cerrar sesión', async () => {
        const w = await montar();
        expect(w.findAll('form')).toHaveLength(0);
        expect(w.findAll('input, select')).toHaveLength(0);
        expect(document.querySelector('[role="dialog"]')).toBeNull();
        expect(w.find('[data-testid="iniciales"]').text()).toBe('RS');
        expect(w.find('[data-testid="rol"]').text()).toBe('Cliente');
        expect(opciones(w)).toEqual(['Datos personales y teléfono', 'Cambiar contraseña', 'Datos fiscales (CFDI)', 'Resumen de compras', 'Solicitar ser organizador', 'Mis solicitudes']);
        await w.find('[data-testid="cerrar-sesion"]').trigger('click');
        expect(logout).toHaveBeenCalled();
    });

    it.each([
        ['organizador', 'Organizador', true, true, ['Corte de caja', 'Taquilla POS', 'Control de acceso', 'Mis boletos', 'Mis solicitudes']],
        ['vendedor', 'Cajero', false, false, ['Mi caja']],
        ['acceso', 'Personal de puerta', false, false, ['Control de acceso']],
        ['admin', 'Administrador', false, false, ['Explorar cartelera']],
    ])('rol %s: grupos y accesos que le corresponden', async (rol, etiqueta, fiscales, expediente, accesos) => {
        user.value = { ...user.value, rol };
        const w = await montar();
        expect(w.find('[data-testid="rol"]').text()).toBe(etiqueta);
        expect(w.find('[data-testid="opcion-fiscales"]').exists()).toBe(fiscales);
        expect(w.find('[data-testid="opcion-expediente"]').exists()).toBe(expediente);
        expect(w.findAll('[data-testid="mas-opciones"] [data-testid="titulo-opcion"]').map((o) => o.text())).toEqual(accesos);
        if (!fiscales) expect(api.get).not.toHaveBeenCalled();
    });

    it('los subtítulos dicen el estado real', async () => {
        user.value = { ...user.value, rol: 'organizador', telefono: '5512345678' };
        let w = await montar({ expediente: { data: { cambios: [], documentos: [], fiscales: {} } } });
        expect(subtitulo(w, 'datos')).toBe('Rodrigo Sánchez · Teléfono sin verificar');
        expect(subtitulo(w, 'fiscales')).toBe('Sin configurar');
        expect(subtitulo(w, 'expediente')).toBe('Aprobado');
        expect(subtitulo(w, 'contrasena')).toBe('Actualiza tu clave con verificación OTP');
        w.unmount();
        user.value = { ...user.value, telefono_verificado_at: '2026-11-01' };
        w = await montar({ datos: { data: FISCALES }, expediente: { data: { cambios: [{ id: 1, estatus: 'en_revision' }], documentos: [], fiscales: {} } } });
        expect(subtitulo(w, 'datos')).toContain('Teléfono verificado ✓');
        expect(subtitulo(w, 'fiscales')).toBe('RFC XAXX010101000');
        expect(subtitulo(w, 'expediente')).toBe('En revisión');
    });

    it('si una consulta falla no inventa el estado', async () => {
        const w = await montar();
        w.unmount();
        api.get.mockRejectedValue(new Error('x'));
        montado = mount(Perfil, { attachTo: document.body, global: { stubs: { RouterLink: RouterLinkStub } } });
        await flushPromises();
        expect(subtitulo(montado, 'fiscales')).toBe('No se pudo consultar');
    });

    it('cada opción abre solo su sección y se puede cerrar', async () => {
        const w = await montar();
        let d = await abrir(w, 'contrasena');
        expect(d.find('h2').text()).toBe('Cambiar contraseña');
        expect(d.find('[data-testid="enviar-otp"]').exists()).toBe(true);
        expect(d.findAll('input')).toHaveLength(0);
        await d.find('button[aria-label="Cerrar"]').trigger('click');
        expect(document.querySelector('[role="dialog"]')).toBeNull();
        d = await abrir(w, 'datos');
        expect(d.findAll('form')).toHaveLength(1);
    });

    it('guarda datos personales por PATCH, refresca al usuario compartido y confirma', async () => {
        api.patch.mockResolvedValue({});
        const d = await abrir(await montar(), 'datos');
        await d.find('input[type="tel"]').setValue('5512345678');
        await d.find('form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith('/api/user/perfil', { nombre: 'Rodrigo Sánchez', telefono: '5512345678' }, { silencioso: true });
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

    it('envía los datos fiscales, actualiza el subtítulo y el éxito se borra al editar', async () => {
        api.put.mockResolvedValue({});
        const w = await montar();
        const d = await abrir(w, 'fiscales');
        await llenarFiscal(d);
        await d.find('form').trigger('submit');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/perfil/datos-fiscales', expect.objectContaining({ rfc: 'XAXX010101000', regimen_fiscal: '605', codigo_postal: '06000', uso_cfdi: 'G03', correo_facturacion: null }), { silencioso: true });
        expect(d.text()).toContain('Datos fiscales guardados.');
        expect(subtitulo(w, 'fiscales')).toBe('RFC XAXX010101000');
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
