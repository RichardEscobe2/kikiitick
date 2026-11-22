import { describe, expect, it, vi } from 'vitest';
import { ApiError, crearApi, normalizarError } from '../useApi';

const respuesta = (status, data = {}, headers = {}) => ({ response: { status, data, headers } });

describe('normalizarError', () => {
    const errorDeRed = (extra = {}) => Object.assign(new Error('Network Error'), { isAxiosError: true, request: {}, ...extra });

    it('sin respuesta de un error de axios = problema de red', () => {
        const e = normalizarError(errorDeRed());
        expect(e).toBeInstanceOf(ApiError);
        expect(e).toMatchObject({ status: 0, red: true });
        expect(e.message).toMatch(/conexión/i);
    });

    it('un timeout se explica como tal', () => {
        const e = normalizarError(errorDeRed({ code: 'ECONNABORTED' }));
        expect(e.red).toBe(true);
        expect(e.message).toMatch(/tardó demasiado/i);
    });

    it('un error de programación (no de red) no se disfraza de "sin conexión"', () => {
        const e = normalizarError(new TypeError('x is undefined'));
        expect(e.red).toBe(false);
        expect(e.message).toMatch(/inesperado/i);
        expect(e.original).toBeInstanceOf(TypeError);
    });

    it('401 usa el mensaje del servidor (credenciales incorrectas) y descarta el genérico "Unauthenticated."', () => {
        expect(normalizarError(respuesta(401, { message: 'Las credenciales proporcionadas son incorrectas.' })).message).toBe('Las credenciales proporcionadas son incorrectas.');
        expect(normalizarError(respuesta(401, { message: 'Unauthenticated.' })).message).toMatch(/sesión expiró/i);
    });

    it('422 conserva los errores por campo y el mensaje del servidor', () => {
        const e = normalizarError(respuesta(422, { message: 'Datos inválidos', errors: { rfc: ['El RFC no es válido'] } }));
        expect(e.status).toBe(422);
        expect(e.errores).toEqual({ rfc: ['El RFC no es válido'] });
        expect(e.primerError('rfc')).toBe('El RFC no es válido');
        expect(e.primerError('otro')).toBeNull();
    });

    it('403, 404 y 409 usan el mensaje del backend y, si no hay, uno por defecto', () => {
        expect(normalizarError(respuesta(403, { message: 'Tu taquilla está inactiva.' })).message).toBe('Tu taquilla está inactiva.');
        expect(normalizarError(respuesta(403)).message).toMatch(/permiso/i);
        expect(normalizarError(respuesta(404)).message).toMatch(/no encontramos/i);
        expect(normalizarError(respuesta(409, { message: 'La cotización venció.' })).message).toBe('La cotización venció.');
    });

    it('429 informa cuántos segundos esperar con Retry-After', () => {
        const e = normalizarError(respuesta(429, {}, { 'retry-after': '42' }));
        expect(e.reintentarEn).toBe(42);
        expect(e.message).toMatch(/42 segundos/);
        expect(normalizarError(respuesta(429)).message).toMatch(/demasiados/i);
    });

    it('un 503 ESPERADO (con `codigo`) conserva su mensaje para el usuario; sin `codigo` sigue siendo genérico', () => {
        const e = normalizarError(respuesta(503, { message: 'El pago en línea no está disponible por el momento.', codigo: 'pago_no_configurado' }));
        expect(e.message).toBe('El pago en línea no está disponible por el momento.');
        expect(e.codigo).toBe('pago_no_configurado');
        expect(normalizarError(respuesta(503, { message: 'Service Unavailable' })).message).toMatch(/servidor/i);
    });

    it('5xx no filtra el mensaje interno del servidor', () => {
        const e = normalizarError(respuesta(500, { message: 'SQLSTATE[HY000] ...' }));
        expect(e.message).not.toMatch(/SQLSTATE/);
        expect(e.message).toMatch(/servidor/i);
    });

    it('reutiliza un ApiError ya normalizado', () => {
        const e = normalizarError(respuesta(403));
        expect(normalizarError(e)).toBe(e);
    });
});

describe('crearApi', () => {
    const montar = (http, haySesion = () => true) => {
        const toast = { error: vi.fn(), aviso: vi.fn() };
        const alExpirarSesion = vi.fn();
        return { api: crearApi({ http, toast, alExpirarSesion, haySesion }), toast, alExpirarSesion };
    };

    it('devuelve solo data en respuestas correctas', async () => {
        const http = { request: vi.fn().mockResolvedValue({ data: { ok: true } }) };
        const { api } = montar(http);
        expect(await api.get('/api/x', { params: { a: 1 } })).toEqual({ ok: true });
        expect(http.request).toHaveBeenCalledWith({ method: 'get', url: '/api/x', params: { a: 1 } });
        await api.post('/api/y', { b: 2 });
        expect(http.request).toHaveBeenLastCalledWith({ method: 'post', url: '/api/y', data: { b: 2 } });
    });

    it('401 expira la sesión una vez y avisa', async () => {
        const { api, toast, alExpirarSesion } = montar({ request: vi.fn().mockRejectedValue(respuesta(401)) });
        await expect(api.get('/api/x')).rejects.toMatchObject({ status: 401 });
        expect(alExpirarSesion).toHaveBeenCalledTimes(1);
        expect(toast.aviso).toHaveBeenCalledTimes(1);
    });

    it('un 401 SIN sesión (p. ej. credenciales incorrectas al iniciar sesión) es un error normal del formulario, no una sesión expirada', async () => {
        const { api, toast, alExpirarSesion } = montar({ request: vi.fn().mockRejectedValue(respuesta(401, { message: 'Las credenciales proporcionadas son incorrectas.' })) }, () => false);
        await expect(api.post('/api/login', {})).rejects.toMatchObject({ status: 401, message: 'Las credenciales proporcionadas son incorrectas.' });
        expect(alExpirarSesion).not.toHaveBeenCalled();
        expect(toast.aviso).not.toHaveBeenCalled();
        expect(toast.error).not.toHaveBeenCalled();
    });

    it('con sesion:false un 401 no expira la sesión (la vista ofrece volver a iniciar sin perder su estado)', async () => {
        const { api, alExpirarSesion, toast } = montar({ request: vi.fn().mockRejectedValue(respuesta(401)) });
        await expect(api.post('/api/boletos/reservar', {}, { sesion: false, silencioso: true })).rejects.toMatchObject({ status: 401 });
        expect(alExpirarSesion).not.toHaveBeenCalled();
        expect(toast.aviso).not.toHaveBeenCalled();
    });

    it('403, 429, 5xx y red muestran toast; 404, 409 y 422 los maneja el formulario', async () => {
        for (const [status, avisa] of [[403, true], [429, true], [500, true], [0, true], [404, false], [409, false], [422, false]]) {
            const rechazo = status === 0 ? Object.assign(new Error('Network Error'), { isAxiosError: true, request: {} }) : respuesta(status);
            const { api, toast } = montar({ request: vi.fn().mockRejectedValue(rechazo) });
            await expect(api.get('/api/x')).rejects.toBeInstanceOf(ApiError);
            expect(toast.error).toHaveBeenCalledTimes(avisa ? 1 : 0);
        }
    });

    it('silencioso evita el toast pero sigue rechazando', async () => {
        const { api, toast } = montar({ request: vi.fn().mockRejectedValue(respuesta(500)) });
        await expect(api.get('/api/x', { silencioso: true })).rejects.toMatchObject({ status: 500 });
        expect(toast.error).not.toHaveBeenCalled();
    });

    it('el parámetro silencioso no viaja al servidor', async () => {
        const http = { request: vi.fn().mockResolvedValue({ data: {} }) };
        const { api } = montar(http);
        await api.get('/api/x', { silencioso: true });
        expect(http.request.mock.calls[0][0]).not.toHaveProperty('silencioso');
    });
});
