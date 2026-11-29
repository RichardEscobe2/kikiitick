import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

const post = vi.fn();
const fetchUser = vi.fn();
vi.mock('../../composables/useAuth', () => ({ axios: { post: (...a) => post(...a) }, useAuth: () => ({ fetchUser }) }));

import QuickAuthModal from '../QuickAuthModal.vue';
import { useAuthModal } from '../../composables/useAuthModal';

const modal = useAuthModal();
const CLAVE = 'Segura#2026x';
const enDoc = (s) => document.querySelector(s);
const escribir = async (campo, valor) => { campo.value = valor; campo.dispatchEvent(new Event('input')); await nextTick(); };
const enviar = async () => { enDoc('[role="dialog"] form').dispatchEvent(new Event('submit')); await flushPromises(); };

/** Deja el modal en el paso del código tras un inicio de sesión de una cuenta sin verificar. */
async function hastaElCodigo(alEntrar) {
    const w = mount(QuickAuthModal, { global: { stubs: { teleport: false, transition: false } }, attachTo: document.body });
    modal.openAuthModal(alEntrar, 'login');
    await flushPromises();
    post.mockRejectedValueOnce({ response: { status: 403, data: {} } }).mockResolvedValueOnce({});
    await escribir(enDoc('input[type="email"]'), 'n@gmail.com');
    await escribir(enDoc('input[autocomplete="current-password"]'), CLAVE);
    await enviar();
    await escribir(enDoc('input[maxlength="6"]'), '123456');
    post.mockClear();

    return w;
}

describe('QuickAuthModal · verificar el código no inicia sesión', () => {
    let w;
    beforeEach(() => { post.mockReset(); fetchUser.mockReset(); });
    afterEach(() => { modal.closeAuthModal(); w?.unmount(); document.body.innerHTML = ''; });

    it('tras verificar entra con las credenciales escritas y retoma la acción pendiente', async () => {
        const retomar = vi.fn();
        w = await hastaElCodigo(retomar);
        post.mockResolvedValue({});
        await enviar();
        expect(post.mock.calls).toEqual([
            ['/api/verificar-codigo', { correo: 'n@gmail.com', codigo: '123456' }],
            ['/api/login', { correo: 'n@gmail.com', contrasena: CLAVE }],
        ]);
        expect(retomar).toHaveBeenCalledTimes(1);
        expect(modal.isOpen.value).toBe(false);
    });

    it('si no puede entrar, pide iniciar sesión sin perder el correo', async () => {
        const retomar = vi.fn();
        w = await hastaElCodigo(retomar);
        post.mockResolvedValueOnce({}).mockRejectedValueOnce({ response: { status: 429, data: {} } });
        await enviar();
        expect(retomar).not.toHaveBeenCalled();
        expect(enDoc('[role="dialog"]').textContent).toContain('Tu cuenta quedó verificada. Inicia sesión para continuar.');
        expect(enDoc('input[type="email"]').value).toBe('n@gmail.com');
    });

    it('un código rechazado no intenta iniciar sesión', async () => {
        w = await hastaElCodigo(vi.fn());
        post.mockRejectedValueOnce({ response: { status: 422, data: { message: 'El código no es correcto o venció. Solicita uno nuevo.' } } });
        await enviar();
        expect(post).toHaveBeenCalledTimes(1);
        expect(enDoc('[role="dialog"]').textContent).toContain('El código no es correcto o venció');
    });
});
