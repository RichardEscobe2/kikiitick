import { DOMWrapper, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn(), del: vi.fn() };
const abrirEnOtraApp = vi.fn(() => false);
const user = ref(null);
const fetchUser = vi.fn();
vi.mock('../../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../../composables/useNativo', () => ({ useNativo: () => ({ abrirEnOtraApp }) }));
vi.mock('../../../composables/useAuth', () => ({ useAuth: () => ({ user, fetchUser }) }));

import CampoTelefono from '../CampoTelefono.vue';
import VerificarTelefono from '../VerificarTelefono.vue';
import { errorTelefono, formatearTelefono, normalizarTelefono, separarTelefono } from '../../../utils/telefono';

describe('Teléfono: utilidades', () => {
    it('normaliza, separa la lada y formatea', () => {
        expect(normalizarTelefono('5512345678')).toBe('+525512345678');
        expect(normalizarTelefono('+5215512345678')).toBe('+525512345678');
        expect(normalizarTelefono('+52551234567')).toBeNull();
        expect(normalizarTelefono('12345')).toBeNull();
        expect(separarTelefono('+522201679243')).toEqual({ iso: 'MX', local: '2201679243' });
        expect(separarTelefono('+14155550100')).toEqual({ iso: 'US', local: '4155550100' });
        expect(separarTelefono('+447911123456')).toEqual({ iso: 'OTRO', local: '447911123456' });
        expect(formatearTelefono('+525512345678')).toBe('+52 5512345678');
        expect(formatearTelefono('+447911123456')).toBe('+447911123456');
    });

    it.each([
        ['+525512345678', ''], ['', ''], ['+34612345678', ''], ['+5491123456789', ''], ['+447911123456', ''],
        ['+52123', 'exactamente 10 dígitos'], ['+3461234567', 'exactamente 9 dígitos'], ['+54911', '10 u 11 dígitos'], ['+44', 'prefijo'],
    ])('valida %s según su país', (valor, mensaje) => {
        if (mensaje) expect(errorTelefono(valor)).toContain(mensaje);
        else expect(errorTelefono(valor)).toBe('');
    });
});

describe('Campo de teléfono con lada', () => {
    const montar = (inicial = '') => {
        const valor = ref(inicial);
        const w = mount(defineComponent({ render: () => h(CampoTelefono, { modelValue: valor.value, 'onUpdate:modelValue': (v) => { valor.value = v; }, id: 'tel' }) }));

        return { w, valor, pais: () => w.find('[data-testid="pais-telefono"]'), numero: () => w.find('[data-testid="numero-telefono"]') };
    };

    it('ofrece los países pedidos con bandera, código ISO y lada; México por defecto', () => {
        const { pais, numero } = montar();
        expect(pais().element.value).toBe('MX');
        expect(pais().findAll('option').map((o) => o.text())).toEqual(['🇲🇽 MX +52', '🇺🇸 US +1', '🇨🇴 CO +57', '🇦🇷 AR +54', '🇪🇸 ES +34', '🇨🇱 CL +56', '🇵🇪 PE +51', '🌐 Otro +']);
        expect(pais().classes()).toContain('tabular');
        expect(numero().attributes()).toMatchObject({ inputmode: 'numeric', placeholder: '10 dígitos', id: 'tel' });
    });

    it('al editar un número guardado separa la lada del número local', () => {
        const { pais, numero } = montar('+522201679243');
        expect(pais().element.value).toBe('MX');
        expect(numero().element.value).toBe('2201679243');
    });

    it('solo admite dígitos, hasta el largo del país, y entrega E.164 sin teclear +52', async () => {
        const { numero, valor } = montar();
        await numero().setValue('55a 1234-5678 99');
        expect(numero().element.value).toBe('5512345678');
        expect(valor.value).toBe('+525512345678');
        await numero().setValue('');
        expect(valor.value).toBe('');
    });

    it('cambiar de país cambia la lada y recorta lo que sobra', async () => {
        const { pais, numero, valor } = montar('+525512345678');
        await pais().setValue('ES');
        expect(valor.value).toBe('+34551234567');
        expect(numero().element.value).toBe('551234567');
    });

    it('el país elegido se conserva con el campo vacío y pegar un «+» lo cambia', async () => {
        const { pais, numero, valor } = montar();
        await pais().setValue('CO');
        await numero().setValue('3001234567');
        await numero().setValue('');
        expect(pais().element.value).toBe('CO');
        await numero().setValue('+1 (415) 555-0100');
        expect(pais().element.value).toBe('US');
        expect(valor.value).toBe('+14155550100');
    });

    it('sigue al valor que llega de fuera', async () => {
        const { pais, numero, valor } = montar();
        valor.value = '+51987654321';
        await flushPromises();
        expect([pais().element.value, numero().element.value]).toEqual(['PE', '987654321']);
    });
});

const SOLICITUD = { modo: 'abrir', deep_link: 'https://t.me/KikiiTickBot?start=abc', expires_in: 600, reenviar_en: 60, telefono: '+525512345678', bot: 'KikiiTickBot' };
const pendiente = (mas = {}) => ({ telegram: 'disponible', verificado: false, telefono: '+525512345678', pendiente: { telefono: '+525512345678', expires_in: 590, paso: 'abrir', codigo_activo: false, reenviar_en: 0, intentos_restantes: 5, ...mas } });

describe('Mi perfil · verificar con código por Telegram', () => {
    let w;
    let estado;
    let modo;

    const montar = async (telefono = '+525512345678') => {
        w = mount(VerificarTelefono, { props: { telefono }, attachTo: document.body });
        await flushPromises();

        return w;
    };
    const hoja = () => document.querySelector('[role="dialog"]');
    const enHoja = (s) => new DOMWrapper(hoja()).find(s);
    const abrir = async () => { await w.find('[data-testid="enviar-codigo"]').trigger('click'); await flushPromises(); };
    const pasan = async (ms) => { await vi.advanceTimersByTimeAsync(ms); await flushPromises(); };
    const escribir = async (codigo) => {
        const cajas = new DOMWrapper(hoja()).findAll('input');
        for (let i = 0; i < codigo.length; i++) await cajas[i].setValue(codigo[i]);
    };
    const enviar = async () => { await enHoja('[data-testid="paso-codigo"]').trigger('submit'); await flushPromises(); };

    beforeEach(() => {
        vi.useFakeTimers();
        vi.clearAllMocks();
        user.value = { telefono: '+525512345678', telefono_verificado_at: null };
        modo = 'abrir';
        estado = { ...pendiente(), pendiente: null };
        api.get.mockImplementation(async () => estado);
        api.post.mockImplementation(async (url) => {
            if (url.endsWith('iniciar-verificacion')) { estado = pendiente({ paso: modo, reenviar_en: modo === 'codigo' ? 60 : 0 }); return { ...SOLICITUD, modo }; }
            if (url.endsWith('reenviar-codigo')) { estado = pendiente({ paso: 'codigo', reenviar_en: 60 }); return { message: 'Te enviamos un código nuevo por Telegram.', reenviar_en: 60 }; }

            return { message: 'Número verificado.' };
        });
    });
    afterEach(() => { w?.unmount(); document.body.innerHTML = ''; vi.useRealTimers(); });

    it('«Pendiente de verificar» y «Enviar código por Telegram»; con el número incompleto no lo ofrece', async () => {
        await montar();
        expect(w.find('[data-testid="estado-telefono"]').text()).toBe('Pendiente de verificar');
        expect(w.find('[data-testid="enviar-codigo"]').text()).toBe('Enviar código por Telegram');
        await w.setProps({ telefono: '+5255' });
        expect(w.find('[data-testid="enviar-codigo"]').exists()).toBe(false);
    });

    it('verificado: insignia «Verificado» y sin botón; con otro número vuelve a ofrecerlo', async () => {
        user.value = { ...user.value, telefono_verificado_at: '2026-11-29', telegram_username: 'ana' };
        await montar();
        expect(w.find('[data-testid="estado-telefono"]').text()).toBe('Verificado · @ana');
        expect(w.find('[data-testid="enviar-codigo"]').exists()).toBe(false);
        await w.setProps({ telefono: '+525599990000' });
        await abrir();
        expect(api.post).toHaveBeenCalledWith('/api/perfil/telefono/iniciar-verificacion', { telefono: '+525599990000' }, { silencioso: true });
    });

    it('primera vez: paso 1 abre el bot y el paso 2 está visible en la misma hoja', async () => {
        await montar();
        await abrir();
        const enlace = enHoja('[data-testid="abrir-bot"]');
        expect(enlace.text()).toBe('Abrir @KikiiTickBot en Telegram');
        expect(enlace.attributes()).toMatchObject({ href: SOLICITUD.deep_link, target: '_blank' });
        expect(enHoja('[data-testid="paso-bot"]').text()).toContain('Compartir mi número');
        expect(new DOMWrapper(hoja()).findAll('input')).toHaveLength(6);
        expect(enHoja('[data-testid="confirmar-codigo"]').text()).toBe('Confirmar código');
        expect(enHoja('[data-testid="confirmar-codigo"]').attributes('disabled')).toBeDefined();
        expect(enHoja('[data-testid="reenviar-codigo"]').attributes('disabled')).toBeDefined();
        expect(enHoja('[data-testid="estado-envio"]').text()).toContain('Esperando a que abras el bot');
    });

    it('con chat ya vinculado abre directo las 6 casillas y «Verificar código»', async () => {
        modo = 'codigo';
        await montar();
        await abrir();
        expect(hoja().querySelector('[data-testid="paso-bot"]')).toBeNull();
        expect(hoja().textContent).toContain('Enviamos un código de 6 dígitos');
        expect(hoja().textContent).toContain('+52 5512345678');
        expect(new DOMWrapper(hoja()).findAll('input')).toHaveLength(6);
        expect(enHoja('[data-testid="confirmar-codigo"]').text()).toBe('Verificar código');
    });

    it('el avance del bot se refleja al consultar cada 3 s y al volver a la página', async () => {
        await montar();
        await abrir();
        estado = pendiente({ paso: 'contacto' });
        await pasan(3000);
        expect(enHoja('[data-testid="estado-envio"]').text()).toContain('Compartir mi número');
        estado = pendiente({ paso: 'codigo', reenviar_en: 60 });
        document.dispatchEvent(new Event('visibilitychange'));
        await flushPromises();
        expect(enHoja('[data-testid="estado-envio"]').text()).toContain('Código enviado');
    });

    it('el código correcto se envía al servidor, celebra, actualiza el perfil y cierra', async () => {
        modo = 'codigo';
        await montar();
        await abrir();
        await escribir('482913');
        await enviar();
        expect(api.post).toHaveBeenCalledWith('/api/perfil/telefono/confirmar-codigo', { codigo: '482913' }, { silencioso: true });
        expect(enHoja('[data-testid="verificacion-lista"]').text()).toContain('Número verificado');
        expect(fetchUser).toHaveBeenCalled();
        await pasan(2300);
        api.get.mockClear();
        await pasan(9000);
        expect(api.get).not.toHaveBeenCalled();
    });

    it.each([
        'El código no es correcto. Te quedan 4 intentos.',
        'El código venció o ya no sirve. Pide uno nuevo.',
        'Demasiados intentos. Ese código ya no sirve: pide uno nuevo.',
    ])('muestra el rechazo del servidor y limpia las casillas: %s', async (mensaje) => {
        modo = 'codigo';
        await montar();
        await abrir();
        api.post.mockRejectedValueOnce(Object.assign(new Error('x'), { errores: { codigo: [mensaje] } }));
        await escribir('000000');
        await enviar();
        expect(enHoja('[data-testid="error-codigo"]').text()).toBe(mensaje);
        expect(new DOMWrapper(hoja()).findAll('input').map((i) => i.element.value).join('')).toBe('');
        expect(fetchUser).not.toHaveBeenCalled();
    });

    it('con menos de 6 dígitos no envía nada', async () => {
        modo = 'codigo';
        await montar();
        await abrir();
        api.post.mockClear();
        await escribir('4829');
        await enviar();
        expect(api.post).not.toHaveBeenCalled();
    });

    it('«Reenviar código» cuenta 60 s antes de habilitarse', async () => {
        modo = 'codigo';
        await montar();
        await abrir();
        const boton = () => enHoja('[data-testid="reenviar-codigo"]');
        expect(boton().text()).toContain('(60 s)');
        expect(boton().attributes('disabled')).toBeDefined();
        api.get.mockImplementation(async () => { throw new Error('sin red'); }); // solo cuenta el reloj local
        await pasan(30000);
        expect(boton().text()).toContain('(30 s)');
        await pasan(30000);
        expect(boton().text()).toBe('Reenviar código');
        await boton().trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/perfil/telefono/reenviar-codigo', {}, { silencioso: true });
        expect(hoja().textContent).toContain('Te enviamos un código nuevo');
        expect(boton().text()).toContain('(60 s)');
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

    it('al cerrar la hoja deja de consultar; al reabrirla no pide otra solicitud', async () => {
        await montar();
        await abrir();
        await enHoja('[aria-label="Cerrar"]').trigger('click');
        api.get.mockClear();
        await pasan(9000);
        expect(api.get).not.toHaveBeenCalled();
        await abrir();
        expect(api.post).toHaveBeenCalledTimes(1);
    });

    it('si la solicitud deja de valer ofrece empezar de nuevo', async () => {
        await montar();
        await abrir();
        estado = { ...pendiente(), pendiente: null };
        await pasan(3000);
        expect(hoja().textContent).toContain('venció o ya no es válida');
        await enHoja('[data-testid="empezar-de-nuevo"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledTimes(2);
    });

    it('un error al pedirlo se muestra y no abre la hoja', async () => {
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
        expect(w.find('[data-testid="enviar-codigo"]').exists()).toBe(false);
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
