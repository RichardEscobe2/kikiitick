import axios from 'axios';
import router from '../router';
import { useAuth } from './useAuth';
import { useToast } from './useToast';

/** Error de API ya normalizado: mismo formato sin importar qué endpoint o código lo originó. */
export class ApiError extends Error {
    constructor({ status, message, errores = {}, reintentarEn = null, red = false, original = null, codigo = null }) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errores = errores;
        this.reintentarEn = reintentarEn;
        this.red = red;
        this.codigo = codigo;
        this.original = original;
    }

    primerError(campo) {
        return this.errores?.[campo]?.[0] ?? null;
    }
}

const POR_DEFECTO = {
    401: 'Tu sesión expiró. Inicia sesión de nuevo.',
    403: 'No tienes permiso para realizar esta acción.',
    404: 'No encontramos lo que buscabas.',
    409: 'La acción no se puede completar en el estado actual.',
    413: 'El archivo es demasiado grande para enviarlo.',
    422: 'Revisa los datos del formulario.',
    429: 'Demasiados intentos. Espera un momento e inténtalo de nuevo.',
};

export function normalizarError(error) {
    if (error instanceof ApiError) return error;

    const respuesta = error?.response;
    if (!respuesta) {
        if (error?.code === 'ECONNABORTED' || error?.code === 'ETIMEDOUT') {
            return new ApiError({ status: 0, red: true, original: error, message: 'La solicitud tardó demasiado. Inténtalo de nuevo.' });
        }
        // Solo un error de axios sin respuesta es un problema de red; cualquier otro es un fallo de la propia app.
        if (error?.isAxiosError || error?.message === 'Network Error') {
            return new ApiError({ status: 0, red: true, original: error, message: 'No hay conexión con el servidor. Revisa tu internet e inténtalo de nuevo.' });
        }
        return new ApiError({ status: 0, original: error, message: 'Ocurrió un error inesperado. Recarga la página e inténtalo de nuevo.' });
    }

    const { status, data = {}, headers = {} } = respuesta;
    const base = { status, original: error };

    if (status >= 500) {
        // El detalle de un error interno no es para el usuario, salvo un fallo ESPERADO que el servidor identifica con
        // `codigo` (p. ej. `pago_no_configurado`, 503): su mensaje ya está escrito para el usuario.
        if (data.codigo && data.message) return new ApiError({ ...base, codigo: data.codigo, message: data.message });

        return new ApiError({ ...base, message: 'Ocurrió un error en el servidor. Inténtalo de nuevo en unos minutos.' });
    }
    if (status === 429) {
        const espera = Number.parseInt(headers['retry-after'], 10);
        return new ApiError({
            ...base,
            reintentarEn: Number.isFinite(espera) ? espera : null,
            message: Number.isFinite(espera) ? `Demasiados intentos. Espera ${espera} segundos e inténtalo de nuevo.` : POR_DEFECTO[429],
        });
    }
    if (status === 401) {
        // «Unauthenticated.» es la frase genérica del framework; un mensaje propio (credenciales incorrectas) sí se muestra.
        const propio = data.message && data.message !== 'Unauthenticated.' ? data.message : null;
        return new ApiError({ ...base, message: propio ?? POR_DEFECTO[401] });
    }

    return new ApiError({ ...base, errores: data.errors ?? {}, message: data.message || POR_DEFECTO[status] || 'No se pudo completar la solicitud.' });
}

const METODOS = ['get', 'post', 'put', 'patch', 'delete'];

/**
 * Cliente de API con manejo uniforme. `http` (axios), `toast` y `alExpirarSesion` se inyectan para poder probarlo.
 * 401 → expira la sesión; 403/429/5xx/red → toast; 404/409/422 → los resuelve el formulario o la vista.
 */
export function crearApi({ http, toast, alExpirarSesion, haySesion = () => true }) {
    let expirando = false;

    const ejecutar = async (metodo, url, cuerpoOParams, opciones = {}) => {
        const { silencioso = false, sesion = true, ...resto } = opciones;
        const config = { method: metodo, url, ...resto };
        if (cuerpoOParams !== undefined) config[metodo === 'get' || metodo === 'delete' ? 'params' : 'data'] = cuerpoOParams;

        try {
            const respuesta = await http.request(config);
            return respuesta.data;
        } catch (e) {
            const error = normalizarError(e);

            // Un 401 sin sesión (login fallido) es un error normal del formulario; con sesión significa que expiró.
            if (error.status === 401 && sesion && haySesion()) {
                if (!expirando) {
                    expirando = true;
                    toast.aviso(error.message);
                    alExpirarSesion();
                    setTimeout(() => { expirando = false; }, 1000);
                }
            } else if (!silencioso && (error.red || error.status === 403 || error.status === 429 || error.status >= 500)) {
                toast.error(error.message);
            }

            throw error;
        }
    };

    const api = { ejecutar };
    for (const m of METODOS) api[m === 'delete' ? 'del' : m] = (url, datos, opciones) => ejecutar(m, url, datos, opciones);
    // get(url, { params, silencioso }) se usa como opciones directamente.
    api.get = (url, opciones = {}) => {
        const { params, ...resto } = opciones;
        return ejecutar('get', url, params, resto);
    };

    return api;
}

export function useApi() {
    const auth = useAuth();

    return crearApi({
        http: axios,
        toast: useToast(),
        haySesion: () => auth.isAuthenticated.value,
        alExpirarSesion: () => {
            auth.limpiarSesion();
            router.push({ name: 'Login', query: { redirect: router.currentRoute.value.fullPath } });
        },
    });
}
