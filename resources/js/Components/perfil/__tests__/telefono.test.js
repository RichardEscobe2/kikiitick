import { DOMWrapper, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn(), del: vi.fn() };
const abrirEnOtraApp = vi.fn(() => false);
const user = ref(null);
const fetchUser = vi.fn();
vi.mock('../../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../../composables/useNativo', () => ({ useNativo: () => ({ abrirEnOtraApp }) }));
vi.mock('../../../composables/useAuth', () => ({ useAuth: () => ({ user, fetchUser }) }));

import VerificarTelefono from '../VerificarTelefono.vue';
import { mostrarTelefono, normalizarTelefono, sanearTelefonoPerfil } from '../../../utils/telefono';

const SOLICITUD = { deep_link: 'https://t.me/KikiiTickBot?start=abc', codigo_manual: '482913', expires_in: 600, reenviar_en: 60, telefono: '+525512345678', bot: 'KikiiTickBot' };
const PENDIENTE = { telegram: 'disponible', verificado: false, telefono: '+525512345678', pendiente: { telefono: '+525512345678', expires_in: 590, bot_abierto: false, intentos_restantes: 5 } };
let w;
let estado;

const montar = async (telefono = '5512345678') => {
    w = mount(VerificarTelefono, { props: { telefono }, attachTo: document.body });
    await flushPromises();

    return w;
};
const hoja = () => document.querySelector('[role="dialog"]');
const enHoja = (s) => new DOMWrapper(hoja()).find(s);
const abrir = async () => { await w.find('[data-testid="vincular-telegram"]').trigger('click'); await flushPromises(); };
const pasan = async (ms) => { await vi.advanceTimersByTimeAsync(ms); await flushPromises(); };

describe('Teléfono: utilidades', () => {
    it('sanea, normaliza y muestra', () => {
        expect(sanearTelefonoPerfil('55 1234-5678 99')).toBe('5512345678');
        expect(sanearTelefonoPerfil('+1 (415) 555-0100')).toBe('+14155550100');
        expect(normalizarTelefono('5512345678')).toBe('+525512345678');
        expect(normalizarTelefono('+5215512345678')).toBe('+525512345678');
        expect(normalizarTelefono('12345')).toBeNull();
        expect(mostrarTelefono('+525512345678')).toBe('5512345678');
        expect(mostrarTelefono('+14155550100')).toBe('+14155550100');
    });
});

describe('Mi perfil · verificar por Telegram', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.clearAllMocks();
        user.value = { telefono: '+525512345678', telefono_verificado_at: null };
        estado = { ...PENDIENTE, pendiente: null };
        api.get.mockImplementation(async () => estado);
        api.post.mockImplementation(async () => { estado = PENDIENTE; return SOLICITUD; });
    });
    afterEach(() => { w?.unmount(); document.body.innerHTML = ''; vi.useRealTimers(); });

    it('muestra «Pendiente de verificar» y el botón; sin número no ofrece nada', async () => {
        await montar();
        expect(w.find('[data-testid="estado-telefono"]').text()).toBe('Pendiente de verificar');
        expect(w.find('[data-testid="vincular-telegram"]').text()).toBe('Verificar por Telegram');
        await w.setProps({ telefono: '55' });
        expect(w.find('[data-testid="vincular-telegram"]').exists()).toBe(false);
    });

    it('verificado: insignia y sin botón; al escribir otro número vuelve a ofrecerlo', async () => {
        user.value = { ...user.value, telefono_verificado_at: '2026-11-29', telegram_username: 'ana' };
        await montar();
        expect(w.find('[data-testid="estado-telefono"]').text()).toBe('Verificado por Telegram · @ana');
        expect(w.find('[data-testid="vincular-telegram"]').exists()).toBe(false);
        await w.setProps({ telefono: '5599990000' });
        expect(w.find('[data-testid="estado-telefono"]').text()).toBe('Pendiente de verificar');
        await abrir();
        expect(api.post).toHaveBeenCalledWith('/api/perfil/telefono/iniciar-verificacion', { telefono: '+525599990000' }, { silencioso: true });
    });

    it('abre la hoja con el enlace, los dos pasos, el código y el indicador', async () => {
        await montar();
        await abrir();
        const enlace = enHoja('[data-testid="abrir-bot"]');
        expect(enlace.attributes()).toMatchObject({ href: SOLICITUD.deep_link, target: '_blank' });
        expect(hoja().textContent).toContain('Compartir mi número');
        expect(enHoja('[data-testid="codigo-manual"]').text()).toBe('/verificar 482913');
        expect(enHoja('[data-testid="esperando"]').text()).toContain('Esperando confirmación de Telegram');
    });

    it('en la app el enlace se entrega al puente nativo', async () => {
        abrirEnOtraApp.mockReturnValue(true);
        await montar();
        await abrir();
        const evento = new MouseEvent('click', { cancelable: true });
        enHoja('[data-testid="abrir-bot"]').element.dispatchEvent(evento);
        expect(abrirEnOtraApp).toHaveBeenCalledWith(SOLICITUD.deep_link);
        expect(evento.defaultPrevented).toBe(true);
    });

    it('consulta cada 3 s, avisa que el bot está abierto y celebra y cierra al verificarse', async () => {
        await montar();
        await abrir();
        api.get.mockClear();
        estado = { ...PENDIENTE, pendiente: { ...PENDIENTE.pendiente, bot_abierto: true } };
        await pasan(3000);
        expect(api.get).toHaveBeenCalledTimes(1);
        expect(enHoja('[data-testid="esperando"]').text()).toContain('Bot abierto');
        estado = { ...PENDIENTE, verificado: true, pendiente: null };
        await pasan(3000);
        expect(enHoja('[data-testid="verificacion-lista"]').text()).toContain('Teléfono verificado');
        expect(fetchUser).toHaveBeenCalled();
        await pasan(2300);
        api.get.mockClear();
        await pasan(9000);
        expect(api.get).not.toHaveBeenCalled();
    });

    it('al volver a la página consulta sin esperar y al cerrar la hoja deja de consultar', async () => {
        await montar();
        await abrir();
        api.get.mockClear();
        document.dispatchEvent(new Event('visibilitychange'));
        await flushPromises();
        expect(api.get).toHaveBeenCalledTimes(1);
        await enHoja('[aria-label="Cerrar"]').trigger('click');
        api.get.mockClear();
        await pasan(9000);
        expect(api.get).not.toHaveBeenCalled();
    });

    it('si la solicitud deja de valer ofrece generar otro enlace', async () => {
        await montar();
        await abrir();
        estado = { ...PENDIENTE, pendiente: null };
        await pasan(3000);
        expect(hoja().textContent).toContain('ya no es válida');
        await enHoja('[data-testid="renovar-enlace"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledTimes(2);
    });

    it('un error del servidor se muestra y no abre la hoja', async () => {
        api.post.mockRejectedValue(Object.assign(new Error('x'), { errores: { telefono: ['Ese número ya está verificado en otra cuenta.'] } }));
        await montar();
        await abrir();
        expect(hoja()).toBeNull();
        expect(w.text()).toContain('verificado en otra cuenta');
    });

    it('sin bot configurado lo dice y no ofrece el botón', async () => {
        estado = { ...estado, telegram: 'no_configurado' };
        await montar();
        expect(w.text()).toContain('aún no está disponible');
        expect(w.find('[data-testid="vincular-telegram"]').exists()).toBe(false);
    });

    it('desvincular pide confirmación', async () => {
        user.value = { ...user.value, telefono_verificado_at: '2026-11-29' };
        api.del.mockResolvedValue({});
        await montar();
        await w.find('[data-testid="desvincular-telegram"]').trigger('click');
        expect(api.del).not.toHaveBeenCalled();
        await enHoja('[data-testid="confirmar-desvincular"]').trigger('click');
        await flushPromises();
        expect(api.del).toHaveBeenCalledWith('/api/perfil/telefono', undefined, { silencioso: true });
        expect(fetchUser).toHaveBeenCalled();
    });
});
