import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { put: vi.fn() };
vi.mock('../../../composables/useApi', () => ({ useApi: () => api }));

import CambiarContrasena from '../CambiarContrasena.vue';
import ResumenCompras from '../ResumenCompras.vue';

const err = (status, message, errores = {}) => Object.assign(new Error(message), { status, errores });
const llenar = async (w, actual, nueva, conf = nueva) => {
    const [a, n, c] = w.findAll('input');
    await a.setValue(actual);
    await n.setValue(nueva);
    await c.setValue(conf);
};

describe('CambiarContrasena', () => {
    beforeEach(() => vi.clearAllMocks());

    it('valida en el cliente: actual obligatoria, mínimo 8, distinta y confirmada', async () => {
        const w = mount(CambiarContrasena);
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('Escribe tu contraseña actual.');
        await llenar(w, 'Actual#123', 'corta');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('8+ caracteres con mayúscula, minúscula, número y un carácter especial');
        await llenar(w, 'Actual#123', 'sinmayuscula#1');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('8+ caracteres con mayúscula');
        await llenar(w, 'Actual#123', 'Actual#123');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('distinta a la actual');
        await llenar(w, 'Actual#123', 'Nueva#12345', 'otra');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('no coincide');
        expect(api.put).not.toHaveBeenCalled();
    });

    it('envía a PUT /api/user/contrasena, confirma y vacía el formulario', async () => {
        api.put.mockResolvedValue({ message: 'ok' });
        const w = mount(CambiarContrasena);
        await llenar(w, 'Actual#123', 'Nueva#12345');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/user/contrasena', { contrasena_actual: 'Actual#123', contrasena: 'Nueva#12345', contrasena_confirmation: 'Nueva#12345' }, { silencioso: true });
        expect(w.find('[role="status"]').text()).toContain('Contraseña actualizada');
        expect(w.findAll('input').every((i) => i.element.value === '')).toBe(true);
    });

    it('el error 422 de «contraseña actual incorrecta» cae en su campo', async () => {
        api.put.mockRejectedValue(err(422, 'x', { contrasena_actual: ['La contraseña actual no es correcta.'] }));
        const w = mount(CambiarContrasena);
        await llenar(w, 'mala', 'Nueva#12345');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(w.text()).toContain('La contraseña actual no es correcta.');
        expect(w.text()).toContain('Revisa los campos marcados.');
    });

    it('muestra los requisitos en vivo de la contraseña nueva (los mismos del registro)', async () => {
        const w = mount(CambiarContrasena);
        expect(w.findAll('[data-testid="requisito"]')).toHaveLength(5);
        await w.findAll('input')[1].setValue('Abcdefg1');
        expect(w.findAll('[data-testid="requisito"]').map((i) => i.attributes('data-cumplido'))).toEqual(['true', 'true', 'true', 'true', 'false']);
    });

    it('cada uno de los tres campos tiene su propio botón de mostrar contraseña', async () => {
        const w = mount(CambiarContrasena);
        const botones = w.findAll('[data-testid="alternar-contrasena"]');
        expect(botones).toHaveLength(3);
        expect(w.findAll('input').every((i) => i.attributes('type') === 'password')).toBe(true);
        await botones[1].trigger('click');
        expect(w.findAll('input').map((i) => i.attributes('type'))).toEqual(['password', 'text', 'password']);
    });
});

describe('ResumenCompras', () => {
    it('cuenta boletos activos, órdenes pagadas y total; ignora pendientes de pago', () => {
        const futuro = new Date(Date.now() + 86400000).toISOString();
        const ordenes = [
            { estatus_pago: 'pagado', monto_total: 600, evento: { fecha_hora: futuro }, boletos: [{ estatus: 'pendiente' }, { estatus: 'pendiente' }] },
            { estatus_pago: 'pendiente', monto_total: 999, evento: { fecha_hora: futuro }, boletos: [{}] },
        ];
        const w = mount(ResumenCompras, { props: { ordenes } });
        expect(w.find('[data-testid="activos"]').text()).toBe('2');
        expect(w.find('[data-testid="ordenes"]').text()).toBe('1');
        expect(w.find('[data-testid="total"]').text()).toBe('$600.00');
    });
});
