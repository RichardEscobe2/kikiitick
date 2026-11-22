import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { post: vi.fn(), get: vi.fn() };
const push = vi.fn();
const query = {};
const fetchUser = vi.fn().mockResolvedValue();

vi.mock('../../composables/useApi', () => ({
    useApi: () => api,
    ApiError: class ApiError extends Error { constructor(o) { super(o.message); Object.assign(this, o); } primerError(c) { return this.errores?.[c]?.[0] ?? null; } },
}));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ fetchUser, user: ref(null) }) }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push }), useRoute: () => ({ query }) }));

import { ApiError } from '../../composables/useApi';
import ForgotPasswordView from '../ForgotPasswordView.vue';
import Login from '../Login.vue';
import Register from '../Register.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a :href="typeof to === \'string\' ? to : \'#\'"><slot /></a>' } };
const montar = (c) => mount(c, { global: { stubs } });

describe('Login', () => {
    beforeEach(() => { vi.clearAllMocks(); Object.keys(query).forEach((k) => delete query[k]); });

    const llenar = async (w) => {
        await w.find('input[type="email"]').setValue('a@b.com');
        await w.find('input[type="password"]').setValue('secreta123');
    };

    it('tiene campos con etiqueta, un único h1 y no promete términos que no existen', () => {
        const w = montar(Login);
        expect(w.findAll('h1')).toHaveLength(1);
        expect(w.findAll('label')).toHaveLength(2);
        expect(w.findAll('a[href="#"]')).toHaveLength(0);
        expect(w.text()).not.toMatch(/términos|privacidad/i);
    });

    it('inicia sesión, refresca el usuario y lleva a cada rol a su herramienta', async () => {
        for (const [rol, destino] of [['admin', '/admin/solicitudes'], ['organizador', '/organizador/dashboard'], ['vendedor', '/pos'], ['acceso', '/puerta'], ['cliente', '/']]) {
            api.post.mockResolvedValueOnce({ user: { rol } });
            const w = montar(Login);
            await llenar(w);
            await w.find('form').trigger('submit');
            await flushPromises();
            expect(api.post).toHaveBeenLastCalledWith('/api/login', { correo: 'a@b.com', contrasena: 'secreta123' });
            expect(fetchUser).toHaveBeenCalled();
            expect(push).toHaveBeenLastCalledWith(destino);
        }
    });

    it('regresa a donde iba solo si el destino es una ruta interna', async () => {
        api.post.mockResolvedValue({ user: { rol: 'cliente' } });
        query.redirect = '/mis-boletos';
        let w = montar(Login); await llenar(w); await w.find('form').trigger('submit'); await flushPromises();
        expect(push).toHaveBeenLastCalledWith('/mis-boletos');

        query.redirect = '//sitio-malo.com';
        w = montar(Login); await llenar(w); await w.find('form').trigger('submit'); await flushPromises();
        expect(push).toHaveBeenLastCalledWith('/');
        query.redirect = 'https://sitio-malo.com';
        w = montar(Login); await llenar(w); await w.find('form').trigger('submit'); await flushPromises();
        expect(push).toHaveBeenLastCalledWith('/');
    });

    it('credenciales incorrectas: muestra el mensaje del servidor como alerta y no navega', async () => {
        api.post.mockRejectedValue(new ApiError({ status: 401, message: 'Las credenciales proporcionadas son incorrectas.' }));
        const w = montar(Login);
        await llenar(w);
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('credenciales proporcionadas son incorrectas');
        expect(push).not.toHaveBeenCalled();
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeUndefined();
    });

    it('cuenta sin verificar: ofrece ir a verificarla con su correo', async () => {
        api.post.mockRejectedValue(new ApiError({ status: 403, message: 'Tu cuenta aún no está verificada. Revisa el código que enviamos a tu correo.' }));
        const w = montar(Login);
        await llenar(w);
        await w.find('form').trigger('submit');
        await flushPromises();
        const enlace = w.find('[data-testid="verificar"]');
        expect(enlace.exists()).toBe(true);
    });

    it('mientras envía, el botón queda deshabilitado (sin dobles envíos)', async () => {
        let resolver;
        api.post.mockReturnValue(new Promise((r) => { resolver = r; }));
        const w = montar(Login);
        await llenar(w);
        await w.find('form').trigger('submit');
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeDefined();
        expect(w.find('button[type="submit"]').text()).toMatch(/iniciando/i);
        resolver({ user: { rol: 'cliente' } });
        await flushPromises();
    });
});

describe('Login · contraseña', () => {
    it('ofrece el botón de mostrar contraseña, accesible con teclado', () => {
        const w = montar(Login);
        const b = w.find('[data-testid="alternar-contrasena"]');
        expect(b.exists()).toBe(true);
        expect(b.attributes('tabindex')).toBeUndefined();
        expect(b.attributes('aria-label')).toBe('Mostrar contraseña');
    });
});

describe('Register', () => {
    beforeEach(() => vi.clearAllMocks());

    const llenar = async (w, extra = {}) => {
        const [nombre, correo] = [w.find('input[autocomplete="name"]'), w.find('input[type="email"]')];
        const [pass, confirm] = w.findAll('input[type="password"]');
        await nombre.setValue(extra.nombre ?? 'Ricardo Escobedo');
        await correo.setValue('r@e.com');
        await pass.setValue(extra.pass ?? 'Segura#123');
        await confirm.setValue(extra.confirm ?? 'Segura#123');
        if (extra.terminos !== false) await w.find('[data-testid="acepta-terminos"]').setValue(true);
    };

    it('el botón se habilita solo cuando nombre, correo y contraseña cumplen todo', async () => {
        const w = montar(Register);
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeDefined();
        await llenar(w);
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeUndefined();
        await llenar(w, { pass: 'corta', confirm: 'corta' });
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeDefined();
    });

    it('los requisitos de contraseña se anuncian con texto (no solo color) y se actualizan en vivo', async () => {
        const w = montar(Register);
        await w.findAll('input[type="password"]')[0].setValue('Abcdefg1');
        const items = w.findAll('[data-testid="requisito"]');
        expect(items).toHaveLength(5);
        expect(items.map((i) => i.attributes('data-cumplido'))).toEqual(['true', 'true', 'true', 'true', 'false']);
        expect(items[4].text()).toMatch(/pendiente|falta/i);
    });

    it('un correo sin dominio (arturo@gmail) no habilita el envío y avisa al salir del campo; con dominio sí (RN-24)', async () => {
        const w = montar(Register);
        await llenar(w);
        const correo = w.find('input[type="email"]');
        await correo.setValue('arturo@gmail');
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeDefined();
        expect(w.text()).not.toContain('correo completo');   // todavía escribiendo: sin error
        await correo.trigger('blur');
        expect(w.text()).toContain('Ingresa un correo completo, por ejemplo nombre@dominio.com.');
        await correo.setValue('a@gmail.com');
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeUndefined();
        expect(w.text()).not.toContain('correo completo');
    });

    it('cada campo de contraseña tiene su propio botón de mostrar y revelar uno no revela el otro', async () => {
        const w = montar(Register);
        const botones = w.findAll('[data-testid="alternar-contrasena"]');
        expect(botones).toHaveLength(2);
        await botones[0].trigger('click');
        const campos = w.findAll('input[autocomplete="new-password"]');
        expect(campos[0].attributes('type')).toBe('text');
        expect(campos[1].attributes('type')).toBe('password');
        expect(botones[0].attributes('aria-label')).toBe('Ocultar contraseña');
    });

    it('el nombre solo admite letras: filtra y avisa', async () => {
        const w = montar(Register);
        await w.find('input[autocomplete="name"]').setValue('Ricardo 123 <b>');
        expect(w.find('input[autocomplete="name"]').element.value).toBe('Ricardo  b');
        expect(w.text()).toMatch(/solo puede contener letras/i);
    });

    it('exige aceptar los Términos y condiciones (enlace en pestaña nueva) para habilitar el registro', async () => {
        const w = montar(Register);
        await llenar(w, { terminos: false });
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeDefined();
        const enlace = w.find('a[href="/terminos"]');
        expect(enlace.attributes('target')).toBe('_blank');
        await w.find('[data-testid="acepta-terminos"]').setValue(true);
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeUndefined();
    });

    it('avisa cuando las contraseñas no coinciden', async () => {
        const w = montar(Register);
        await llenar(w, { confirm: 'Otra#1234' });
        expect(w.text()).toMatch(/no coinciden/i);
    });

    it('registra y lleva a verificar el código con el correo', async () => {
        api.post.mockResolvedValue({});
        const w = montar(Register);
        await llenar(w);
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/registro', expect.objectContaining({ correo: 'r@e.com', nombre: 'Ricardo Escobedo', acepta_terminos: true }));
        expect(push).toHaveBeenCalledWith({ name: 'VerificarCodigo', query: { correo: 'r@e.com' } });
    });

    it('un error de validación del servidor se muestra en el formulario', async () => {
        api.post.mockRejectedValue(new ApiError({ status: 422, message: 'Datos inválidos', errores: { correo: ['El correo ya está registrado.'] } }));
        const w = montar(Register);
        await llenar(w);
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(w.text()).toContain('El correo ya está registrado.');
        expect(push).not.toHaveBeenCalled();
    });

    it('ofrece solicitar acceso como organizador sin crear cuentas distintas', () => {
        const w = montar(Register);
        expect(w.find('a[href="/solicitud/nueva"]').exists()).toBe(true);
    });
});

describe('ForgotPasswordView', () => {
    beforeEach(() => vi.clearAllMocks());

    it('envía el correo y pasa a restablecer con él', async () => {
        api.post.mockResolvedValue({});
        const w = montar(ForgotPasswordView);
        await w.find('input[type="email"]').setValue('a@b.com');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/forgot-password', { correo: 'a@b.com' });
        expect(push).toHaveBeenCalledWith({ name: 'reset-password', query: { email: 'a@b.com' } });
    });

    it('si falla muestra el mensaje y permite reintentar', async () => {
        api.post.mockRejectedValue(new ApiError({ status: 429, message: 'Demasiados intentos. Espera 42 segundos e inténtalo de nuevo.' }));
        const w = montar(ForgotPasswordView);
        await w.find('input[type="email"]').setValue('a@b.com');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('42 segundos');
        expect(w.find('button[type="submit"]').attributes('disabled')).toBeUndefined();
    });
});
