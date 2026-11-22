import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), put: vi.fn(), patch: vi.fn() };
const user = ref({ id: 1, nombre: 'Rodrigo Sánchez', correo: 'r@e.com', telefono: '' });
const fetchUser = vi.fn().mockResolvedValue();
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ user, logout: vi.fn(), fetchUser }) }));

import Perfil from '../Perfil.vue';

const CATALOGO = { regimenes_fiscales: [{ clave: '605', descripcion: 'Sueldos y Salarios' }, { clave: '626', descripcion: 'RESICO' }], usos_cfdi: [{ clave: 'G03', descripcion: 'Gastos en general' }] };
const err = (status, message, errores = {}) => Object.assign(new Error(message), { status, errores });

async function montar(datos = { data: null }) {
    api.get.mockImplementation(async (url) => (url === '/api/catalogos' ? CATALOGO : url === '/api/mis-boletos' ? [] : datos));
    const w = mount(Perfil);
    await flushPromises();

    return w;
}
const llenarFiscal = async (w) => {
    const [rfc, razon, cp] = [w.find('input.uppercase'), w.findAll('input[maxlength="255"]')[0], w.find('input[maxlength="5"]')];
    await rfc.setValue('xaxx010101000');
    await razon.setValue('Rodrigo Sánchez Gómez');
    await w.findAll('select')[0].setValue('605');
    await cp.setValue('06000');
    await w.findAll('select')[1].setValue('G03');
};
const formFiscal = (w) => w.findAll('form')[2];

describe('Perfil', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        user.value = { id: 1, nombre: 'Rodrigo Sánchez', correo: 'r@e.com', telefono: '' };
    });

    it('carga las opciones fiscales del catálogo y los datos ya guardados', async () => {
        const w = await montar({ data: { rfc: 'XAXX010101000', razon_social: 'Rodrigo S', regimen_fiscal: '605', codigo_postal: '06000', uso_cfdi: 'G03', correo_facturacion: null } });
        expect(w.find('input.uppercase').element.value).toBe('XAXX010101000');
        expect(w.findAll('select')[0].element.value).toBe('605');
        expect(w.findAll('option').map((o) => o.text())).toContain('605 · Sueldos y Salarios');
        expect(w.text()).toContain('Actualizar datos fiscales');
    });

    it('avisa que falta el teléfono (banner) y deja de avisar cuando existe', async () => {
        expect((await montar()).text()).toContain('Agrega tu teléfono');
        user.value = { ...user.value, telefono: '5512345678' };
        expect((await montar()).text()).not.toContain('Agrega tu teléfono');
    });

    it('guarda datos personales por PATCH, refresca al usuario compartido y confirma', async () => {
        api.patch.mockResolvedValue({});
        const w = await montar();
        await w.find('input[type="tel"]').setValue('5512345678');
        await w.findAll('form')[0].trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith('/api/user/perfil', { nombre: 'Rodrigo Sánchez', telefono: '5512345678' }, { silencioso: true });
        expect(fetchUser).toHaveBeenCalled();
        expect(w.text()).toContain('Datos personales actualizados.');
    });

    it('valida nombre y teléfono antes de enviar', async () => {
        const w = await montar();
        await w.find('input[type="tel"]').setValue('123');
        await w.find('input[type="tel"]').trigger('input');
        await w.findAll('form')[0].trigger('submit');
        expect(api.patch).not.toHaveBeenCalled();
        expect(w.text()).toContain('exactamente 10 dígitos');
    });

    it('los datos fiscales se validan en el cliente con las mismas reglas del servidor', async () => {
        const w = await montar();
        await formFiscal(w).trigger('submit');
        expect(api.put).not.toHaveBeenCalled();
        for (const m of ['formato oficial', 'razón social', 'régimen', 'código postal', 'uso de CFDI']) expect(w.text().toLowerCase()).toContain(m.toLowerCase());
        expect(w.findAll('[role="alert"]').length).toBeGreaterThanOrEqual(5);
    });

    it('envía los datos fiscales por PUT con el RFC en mayúsculas y confirma', async () => {
        api.put.mockResolvedValue({});
        const w = await montar();
        await llenarFiscal(w);
        await formFiscal(w).trigger('submit');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/perfil/datos-fiscales', expect.objectContaining({ rfc: 'XAXX010101000', regimen_fiscal: '605', codigo_postal: '06000', uso_cfdi: 'G03', correo_facturacion: null }), { silencioso: true });
        expect(w.text()).toContain('Datos fiscales guardados.');
    });

    it('un correo de facturación sin dominio (a@gmail) se rechaza con la misma regla del registro; con dominio se envía', async () => {
        api.put.mockResolvedValue({});
        const w = await montar();
        await llenarFiscal(w);
        const correo = formFiscal(w).find('input[type="email"]');
        await correo.setValue('a@gmail');
        await formFiscal(w).trigger('submit');
        expect(api.put).not.toHaveBeenCalled();
        expect(w.text()).toContain('Ingresa un correo completo, por ejemplo nombre@dominio.com.');
        await correo.setValue('facturas@gmail.com');
        await formFiscal(w).trigger('submit');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/perfil/datos-fiscales', expect.objectContaining({ correo_facturacion: 'facturas@gmail.com' }), { silencioso: true });
    });

    it('el mensaje de éxito desaparece en cuanto se vuelve a editar', async () => {
        api.put.mockResolvedValue({});
        const w = await montar();
        await llenarFiscal(w);
        await formFiscal(w).trigger('submit');
        await flushPromises();
        expect(w.text()).toContain('Datos fiscales guardados.');
        await formFiscal(w).find('input[type="email"]').setValue('otro@gmail.com');
        expect(w.text()).not.toContain('Datos fiscales guardados.');
    });

    it('los errores 422 del servidor caen en su campo', async () => {
        api.put.mockRejectedValue(err(422, 'x', { rfc: ['El RFC no es válido en el servidor.'] }));
        const w = await montar();
        await llenarFiscal(w);
        await formFiscal(w).trigger('submit');
        await flushPromises();
        expect(w.text()).toContain('El RFC no es válido en el servidor.');
    });

    it('no promete timbrado inmediato ni validaciones del SAT', async () => {
        const t = (await montar()).text();
        expect(t).not.toMatch(/69-B|lista negra|inmediat|timbrad|validad[oa] (ante|por) el sat/i);
        expect(t).toContain('no se emite automáticamente');
    });
});
