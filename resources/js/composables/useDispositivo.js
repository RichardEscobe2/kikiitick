import { getCurrentScope, onScopeDispose, ref } from 'vue';

/** Sufijo de UserAgent que añade la app Android (skill senior-android-webview). */
export const AGENTE_APP = 'KikiiTickAndroidApp';
export const CONSULTA_MOVIL = '(max-width: 767.98px)';

export const esApp = () => typeof navigator !== 'undefined' && navigator.userAgent.includes(AGENTE_APP);

/** Móvil = menos de 768 px, o dentro de la app Android aunque sea una tableta. Sin `matchMedia` se asume escritorio. */
export function useEsMovil() {
    const consulta = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia(CONSULTA_MOVIL) : null;
    const esMovil = ref(esApp() || Boolean(consulta?.matches));

    if (consulta?.addEventListener) {
        const alCambiar = (e) => { esMovil.value = esApp() || e.matches; };
        consulta.addEventListener('change', alCambiar);
        if (getCurrentScope()) onScopeDispose(() => consulta.removeEventListener('change', alCambiar));
    }

    return esMovil;
}
