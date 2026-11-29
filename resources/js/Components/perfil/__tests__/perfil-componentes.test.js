import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn() };
const user = ref({ correo: 'r@e.com' });
vi.mock('../../../composables/useAuth', () => ({ useAuth: () => ({ user }) }));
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

describe('CambiarContrasena (2 pasos con OTP)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        api.get.mockResolvedValue({ contrasena_disponible: true });
        api.post.mockResolvedValue({ message: 'Te enviamos un código a tu correo.', reenviar_en: 60 });
    });
    afterEach(() => vi.useRealTimers());

    const paso2 = async () => {
        const w = mount(CambiarContrasena);
        await flushPromises();
        await w.find('[data-testid="enviar-otp"]').trigger('click');
        await flushPromises();

        return w;
    };
    const campos = (w) => w.findAll('input');
    const llenar = async (w, actual, nueva, conf = nueva, codigo = '123456') => {
        const [a, c, n, r] = campos(w);
        await a.setValue(actual);
        await c.setValue(codigo);
        await n.setValue(nueva);
        await r.setValue(conf);
    };

    it('paso 1: solo muestra el correo y el botón de envío, sin campos de contraseña', async () => {
        const w = mount(CambiarContrasena);
        await flushPromises();
        expect(w.find('[data-testid="correo-otp"]').text()).toBe('r@e.com');
        expect(w.find('[data-testid="paso-otp"]').text()).toBe('Paso 1 de 2');
        expect(w.findAll('input')).toHaveLength(0);
        expect(api.post).not.toHaveBeenCalled();
    });

    it('pide el código y pasa al paso 2 con un campo numérico de 6 dígitos', async () => {
        const w = await paso2();
        expect(api.post).toHaveBeenCalledWith('/api/perfil/codigo', { proposito: 'contrasena' }, { silencioso: true });
        expect(campos(w)).toHaveLength(4);
        const codigo = w.find('[data-testid="codigo-otp"]');
        expect([codigo.attributes('inputmode'), codigo.attributes('maxlength')]).toEqual(['numeric', '6']);
        await codigo.setValue('12a34b5678');
        expect(codigo.element.value).toBe('123456');
        expect(w.text()).toContain('Te enviamos un código a tu correo.');
    });

    it('si el envío falla se queda en el paso 1 y lo explica', async () => {
        api.post.mockRejectedValue(err(503, 'No pudimos enviarte el código.'));
        const w = await paso2();
        expect(campos(w)).toHaveLength(0);
        expect(w.find('[role="alert"]').text()).toContain('No pudimos enviarte el código.');
    });

    it('si hay que esperar, lo explica, cuenta el tiempo y «Ya tengo un código» entra al paso 2 sin arrastrar el aviso', async () => {
        api.post.mockRejectedValue(Object.assign(err(429, 'Demasiados intentos.'), { reintentarEn: 40 }));
        const w = await paso2();
        expect(w.find('[role="alert"]').text()).toContain('Si ya te llegó uno');
        expect(w.find('[data-testid="enviar-otp"]').text()).toBe('Enviar código OTP (40 s)');
        await w.find('[data-testid="ya-tengo-codigo"]').trigger('click');
        expect(campos(w)).toHaveLength(4);
        expect(w.find('[role="alert"]').exists()).toBe(false);
        w.unmount();
    });

    it('sin canal de entrega lo dice y no deja pedir el código', async () => {
        api.get.mockResolvedValue({ contrasena_disponible: false });
        const w = mount(CambiarContrasena);
        await flushPromises();
        expect(w.find('[data-testid="enviar-otp"]').attributes('disabled')).toBeDefined();
        expect(w.text()).toContain('todavía no está configurado');
    });

    it('«Reenviar código» espera 60 segundos', async () => {
        vi.useFakeTimers();
        const w = await paso2();
        const boton = w.find('[data-testid="reenviar-otp"]');
        expect(boton.text()).toBe('Reenviar código (60 s)');
        expect(boton.attributes('disabled')).toBeDefined();
        await vi.advanceTimersByTimeAsync(59000);
        expect(boton.text()).toBe('Reenviar código (1 s)');
        await vi.advanceTimersByTimeAsync(1000);
        expect(boton.text()).toBe('Reenviar código');
        await boton.trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledTimes(2);
        w.unmount();
    });

    it('el código es obligatorio: sin los 6 dígitos no se envía nada', async () => {
        const w = await paso2();
        for (const codigo of ['', '12345']) {
            await llenar(w, 'Actual#123', 'Nueva#12345', 'Nueva#12345', codigo);
            await w.find('form').trigger('submit');
            expect(w.text()).toContain('código de 6 dígitos que te enviamos');
        }
        expect(api.put).not.toHaveBeenCalled();
    });

    it('valida en el cliente: actual obligatoria, política, distinta y confirmada', async () => {
        const w = await paso2();
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('Escribe tu contraseña actual.');
        await llenar(w, 'Actual#123', 'corta');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('8+ caracteres con mayúscula, minúscula, número y un carácter especial');
        await llenar(w, 'Actual#123', 'Actual#123');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('distinta a la actual');
        await llenar(w, 'Actual#123', 'Nueva#12345', 'otra');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('no coincide');
        expect(api.put).not.toHaveBeenCalled();
    });

    it('envía contraseña y código, confirma y vuelve al paso 1 sin dejar datos', async () => {
        api.put.mockResolvedValue({ message: 'ok' });
        const w = await paso2();
        await llenar(w, 'Actual#123', 'Nueva#12345');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/user/contrasena', { contrasena_actual: 'Actual#123', codigo: '123456', contrasena: 'Nueva#12345', contrasena_confirmation: 'Nueva#12345' }, { silencioso: true });
        expect(w.find('[role="status"]').text()).toContain('Contraseña actualizada');
        expect(campos(w)).toHaveLength(0);
    });

    it.each([
        ['inválido', 'El código no es correcto.'],
        ['vencido', 'El código venció o no se ha solicitado. Pide uno nuevo.'],
    ])('un código %s se muestra junto a su campo y no cambia de paso', async (_, mensaje) => {
        api.put.mockRejectedValue(err(422, 'x', { codigo: [mensaje] }));
        const w = await paso2();
        await llenar(w, 'Actual#123', 'Nueva#12345');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(w.text()).toContain(mensaje);
        expect(campos(w)).toHaveLength(4);
    });

    it('muestra los requisitos en vivo y un botón de ver en cada contraseña', async () => {
        const w = await paso2();
        expect(w.findAll('[data-testid="requisito"]')).toHaveLength(5);
        await campos(w)[2].setValue('Abcdefg1');
        expect(w.findAll('[data-testid="requisito"]').map((i) => i.attributes('data-cumplido'))).toEqual(['true', 'true', 'true', 'true', 'false']);
        expect(w.findAll('[data-testid="alternar-contrasena"]')).toHaveLength(3);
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
