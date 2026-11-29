import { computed, ref } from 'vue';
import { useNativo } from './useNativo';

/**
 * Consentimiento de privacidad y cookies. Las esenciales (sesión y seguridad) no se pueden desactivar; `preferencias`
 * autoriza recordar la ciudad y la vista elegidas, y `analitica` queda registrada para cuando exista (hoy no hay).
 * En la app Android manda el consentimiento nativo: aquí no se vuelve a preguntar.
 */
export const CLAVE_CONSENTIMIENTO = 'kikiitick_cookie_consent';
/** Datos del dispositivo que solo se guardan con permiso de preferencias. */
export const CLAVES_PREFERENCIA = ['kikiitick_selected_city', 'kikiitick_org_events_view', 'kikiitick.eventos.vista', 'kikiitick_pos_view'];

const leer = () => {
    try {
        const d = JSON.parse(localStorage.getItem(CLAVE_CONSENTIMIENTO) ?? 'null');

        return d && typeof d.preferencias === 'boolean' && typeof d.analitica === 'boolean' ? d : null;
    } catch { return null; }
};

// Estado de módulo: banner, pie, perfil y quienes guardan preferencias comparten la misma decisión.
const consentimiento = ref(leer());
const gestionadoPorApp = ref(false);
const configurando = ref(false);

function guardarLocal(preferencias, analitica, origen) {
    consentimiento.value = { preferencias: !!preferencias, analitica: !!analitica, origen, fecha: new Date().toISOString() };
    try {
        localStorage.setItem(CLAVE_CONSENTIMIENTO, JSON.stringify(consentimiento.value));
        if (!preferencias) CLAVES_PREFERENCIA.forEach((c) => localStorage.removeItem(c));
    } catch { /* modo privado: la decisión dura lo que la sesión */ }
}

/** Toma la decisión que la app ya capturó en su pantalla de privacidad (si este contenedor la gestiona). */
export function sincronizarConApp() {
    const crudo = useNativo().consentimientoNativo();
    gestionadoPorApp.value = crudo !== undefined;
    if (!crudo) return;
    try {
        const d = JSON.parse(crudo);
        const actual = consentimiento.value;
        if (!actual || actual.preferencias !== !!d.preferencias || actual.analitica !== !!d.analitica) guardarLocal(d.preferencias, d.analitica, 'app');
    } catch { /* respuesta inesperada: se ignora */ }
}

/** ¿Se puede recordar una preferencia en el dispositivo? Solo se impide cuando la persona lo rechazó. */
export const permitePreferencias = () => consentimiento.value?.preferencias !== false;

export function useConsentimiento() {
    const guardar = ({ preferencias, analitica }) => {
        guardarLocal(preferencias, analitica, 'web');
        useNativo().guardarConsentimientoNativo(!!preferencias, !!analitica);
        configurando.value = false;
    };

    return {
        consentimiento,
        configurando,
        pendiente: computed(() => !consentimiento.value && !gestionadoPorApp.value),
        guardar,
        aceptarTodas: () => guardar({ preferencias: true, analitica: true }),
        soloEsenciales: () => guardar({ preferencias: false, analitica: false }),
        configurar: () => { configurando.value = true; },
    };
}

if (typeof window !== 'undefined') window.KikiiTickConsentimiento = sincronizarConApp;
