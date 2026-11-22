import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const push = vi.fn();
const post = vi.fn();
vi.mock('vue-router', () => ({ useRouter: () => ({ push }), useRoute: () => ({ query: { correo: 'a@gmail.com' } }) }));
vi.mock('../../composables/useAuth', () => ({ axios: { post: (...a) => post(...a) } }));

import VerifyCode from '../VerifyCode.vue';

const stubs = { RouterLink: { template: '<a><slot /></a>' } };

async function verificar() {
    const w = mount(VerifyCode, { global: { stubs }, attachTo: document.body });
    await w.find('input').setValue('1');   // el OTPCodeInput real; el código se fija vía v-model abajo
    w.findComponent({ name: 'VerificationCard' }).vm.$emit('update:code', '123456');
    await flushPromises();
    await w.find('button.w-full.mt-7').trigger('click');
    await flushPromises();

    return w;
}

describe('VerifyCode · éxito del OTP (F1-06)', () => {
    beforeEach(() => { vi.useFakeTimers(); push.mockReset(); post.mockReset(); post.mockResolvedValue({}); });
    afterEach(() => { vi.useRealTimers(); document.body.innerHTML = ''; });

    it('tras verificar aparece el panel con 3 s, barra de progreso y el botón directo', async () => {
        const w = await verificar();
        const panel = w.find('[data-testid="panel-redireccion"]');
        expect(panel.exists()).toBe(true);
        expect(panel.text()).toContain('¡Cuenta activada!');
        expect(w.find('[data-testid="restante"]').text()).toBe('3 s');
        expect(panel.find('[role="progressbar"]').exists()).toBe(true);
        expect(panel.find('[data-testid="ir-ya"]').text()).toBe('Ir a iniciar sesión ahora');
        w.unmount();
    });

    it('el botón de validar queda deshabilitado y no permite un segundo envío', async () => {
        const w = await verificar();
        const boton = w.find('button.w-full.mt-7');
        expect(boton.attributes('disabled')).toBeDefined();
        await boton.trigger('click');
        expect(post).toHaveBeenCalledTimes(1);
        w.unmount();
    });

    it('la cuenta baja cada segundo y a los 3 s navega a /login una sola vez', async () => {
        const w = await verificar();
        vi.advanceTimersByTime(1000);
        await flushPromises();
        expect(w.find('[data-testid="restante"]').text()).toBe('2 s');
        vi.advanceTimersByTime(5000);
        expect(push).toHaveBeenCalledTimes(1);
        expect(push).toHaveBeenCalledWith('/login');
        w.unmount();
    });

    it('«Ir a iniciar sesión ahora» navega de inmediato y no vuelve a navegar al agotarse el tiempo', async () => {
        const w = await verificar();
        await w.find('[data-testid="ir-ya"]').trigger('click');
        expect(push).toHaveBeenCalledTimes(1);
        vi.advanceTimersByTime(10000);
        expect(push).toHaveBeenCalledTimes(1);
        w.unmount();
    });

    it('desmontar la vista durante la cuenta no deja redirección pendiente', async () => {
        const w = await verificar();
        w.unmount();
        vi.advanceTimersByTime(10000);
        expect(push).not.toHaveBeenCalled();
    });
});
