import { computed, ref } from 'vue';
import { RADIO_CERCANIA_KM, ciudadMasCercana } from '../utils/ciudades';
import { permitePreferencias } from './useConsentimiento';

export const CLAVE_CIUDAD = 'kikiitick_selected_city';
/** Tope propio: un WebView sin manejador de permisos puede no responder nunca. */
export const ESPERA_GPS_MS = 15_000;

const leer = () => { try { return localStorage.getItem(CLAVE_CIUDAD) ?? ''; } catch { return ''; } };

// Estado de módulo: la cabecera, la hoja de filtros y la cartelera comparten la misma ciudad. '' = todas.
const ciudad = ref(leer());
const eventos = ref([]);

function elegir(nueva) {
    ciudad.value = nueva ?? '';
    try {
        // Sin permiso de preferencias la ciudad solo vale para esta visita.
        if (ciudad.value && permitePreferencias()) localStorage.setItem(CLAVE_CIUDAD, ciudad.value);
        else localStorage.removeItem(CLAVE_CIUDAD);
    } catch { /* modo privado: la elección dura lo que la sesión */ }
}

/** Ciudades con eventos activos y cuántos tiene cada una. */
const ciudades = computed(() => {
    const conteo = new Map();
    for (const e of eventos.value) if (e.teatro_ciudad) conteo.set(e.teatro_ciudad, (conteo.get(e.teatro_ciudad) ?? 0) + 1);

    return [...conteo.entries()].map(([nombre, total]) => ({ nombre, total })).sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'));
});

/** La cartelera entrega su lista; una ciudad recordada que ya no tiene eventos vuelve a «Todas». */
function publicarEventos(lista) {
    eventos.value = lista ?? [];
    if (eventos.value.length && ciudad.value && !ciudades.value.some((c) => c.nombre === ciudad.value)) elegir('');
    if (eventos.value.length && cercanaPendiente) { cercanaPendiente = false; detectar(); }
}

const posicionActual = () => new Promise((resolver, rechazar) => {
    if (!navigator.geolocation) { rechazar({ code: 0 }); return; }
    const tope = setTimeout(() => rechazar({ code: 3 }), ESPERA_GPS_MS);
    navigator.geolocation.getCurrentPosition(
        (p) => { clearTimeout(tope); resolver([p.coords.latitude, p.coords.longitude]); },
        (e) => { clearTimeout(tope); rechazar(e); },
        { enableHighAccuracy: false, timeout: 10_000, maximumAge: 300_000 },
    );
});

/** Elige la ciudad con eventos más cercana. Nunca lanza: devuelve `{ ok, mensaje }`. La posición no sale del dispositivo. */
async function detectar() {
    let posicion;
    try {
        posicion = await posicionActual();
    } catch (e) {
        return { ok: false, mensaje: e?.code === 1 ? 'No hay permiso de ubicación. Elige una ciudad de la lista.' : 'No pudimos obtener tu ubicación. Elige una ciudad de la lista.' };
    }
    const cercana = ciudadMasCercana(posicion, ciudades.value.map((c) => c.nombre));
    if (!cercana || cercana.km > RADIO_CERCANIA_KM) return { ok: false, mensaje: 'No encontramos eventos cerca de ti. Elige una ciudad de la lista.' };
    elegir(cercana.ciudad);

    return { ok: true, mensaje: `Elegimos ${cercana.ciudad}, la ciudad con eventos más cercana.` };
}

// Pedidos de la app tras su bienvenida: elegir la ciudad cercana (ya con permiso) o abrir el selector.
let cercanaPendiente = false;
const selectorPedido = ref(false);
function elegirCercana() {
    if (eventos.value.length) detectar();
    else cercanaPendiente = true;
}
if (typeof window !== 'undefined') {
    window.KikiiTickUbicacion = elegirCercana;
    window.KikiiTickElegirCiudad = () => { selectorPedido.value = true; };
}

export function useUbicacion() {
    return { selectorPedido, ciudad, ciudades, total: computed(() => eventos.value.length), elegir, publicarEventos, detectar };
}
