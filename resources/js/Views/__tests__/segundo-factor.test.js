import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
const push = vi.fn();
const fetchUser = vi.fn();
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ fetchUser }) }));
vi.mock('vue-router', () => ({ useRoute: () => ({ query: {} }), useRouter: () => ({ push }) }));

import Login from '../Login.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' } };
const entrar = async () => {
    const w = mount(Login, { global: { stubs } });
    await w.find('input[type="email"]').setValue('admin@example.com');
    await w.find('input[type="password"]').setValue('x');
    await w.find('form').trigger('submit');
    await flushPromises();

    return w;
};

describe('Inicio de sesión con segundo factor', () => {
    beforeEach(() => vi.clearAllMocks());

    it('pide el código sin entrar y entra al confirmarlo', async () => {
        api.post.mockResolvedValueOnce({ requiere_segundo_factor: true, desafio: 'abc' });
        const w = await entrar();
        expect(w.find('[data-testid="segundo-factor"]').exists()).toBe(true);
        expect(fetchUser).not.toHaveBeenCalled();

        api.post.mockResolvedValueOnce({ user: { rol: 'admin' } });
        await w.find('#codigo-acceso').setValue('12a3456');
        await w.find('[data-testid="segundo-factor"]').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenLastCalledWith('/api/login/segundo-factor', { desafio: 'abc', codigo: '123456' }, { silencioso: true });
        expect(push).toHaveBeenCalled();
    });

    it('un cliente entra como siempre', async () => {
        api.post.mockResolvedValueOnce({ user: { rol: 'cliente' } });
        const w = await entrar();
        expect(w.find('[data-testid="segundo-factor"]').exists()).toBe(false);
        expect(push).toHaveBeenCalled();
    });

    it('«Volver» regresa a la contraseña vacía', async () => {
        api.post.mockResolvedValueOnce({ requiere_segundo_factor: true, desafio: 'abc' });
        const w = await entrar();
        await w.find('[data-testid="volver-acceso"]').trigger('click');
        expect(w.find('input[type="password"]').element.value).toBe('');
    });
});
