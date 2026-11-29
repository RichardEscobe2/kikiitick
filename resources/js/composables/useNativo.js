/**
 * Único acceso al puente `window.KikiiTickNative` de la app Android. Cada función tiene alternativa web.
 * Por el puente solo viajan textos y números: nunca tokens de QR, cookies ni datos personales.
 */
const puente = () => (typeof window !== 'undefined' ? window.KikiiTickNative : undefined);
const tiene = (metodo) => typeof puente()?.[metodo] === 'function';

/** Vibración háptica: milisegundos o patrón [vibra, pausa, vibra…]. */
function vibrar(patron) {
    if (tiene('vibrar')) puente().vibrar(JSON.stringify([].concat(patron)));
    else navigator.vibrate?.(patron);
}

/** Devuelve 'compartido', 'copiado' o 'no_disponible'. */
async function compartir({ titulo, texto }) {
    if (tiene('compartir')) {
        puente().compartir(titulo, texto);

        return 'compartido';
    }
    try {
        if (navigator.share) {
            await navigator.share({ title: titulo, text: texto });

            return 'compartido';
        }
        if (navigator.clipboard) {
            await navigator.clipboard.writeText(`${titulo}\n${texto}`);

            return 'copiado';
        }
    } catch {
        // El usuario canceló la hoja de compartir: no es un error.
    }

    return 'no_disponible';
}

/**
 * Abre una página externa (pago). En la app se usa Chrome Custom Tabs y la web sigue viva (devuelve true);
 * en el navegador se navega a ella (devuelve false).
 */
function abrirEnlaceExterno(url) {
    if (tiene('abrirEnlaceExterno') && /^https:\/\//i.test(url)) {
        puente().abrirEnlaceExterno(url);

        return true;
    }
    window.location.assign(url);

    return false;
}

/**
 * Enlace que debe abrir otra aplicación (p. ej. Telegram). En la app lo entrega a Android y devuelve true; en el navegador
 * devuelve false para que el propio enlace (en pestaña nueva) lo abra sin abandonar la página.
 */
function abrirEnOtraApp(url) {
    if (!tiene('abrirEnlaceExterno') || !/^https:\/\//i.test(url)) return false;
    puente().abrirEnlaceExterno(url);

    return true;
}

export function useNativo() {
    return {
        /** undefined: este contenedor no gestiona el consentimiento; '' : todavía sin decidir. */
        consentimientoNativo: () => (tiene('consentimientoCookies') ? String(puente().consentimientoCookies() ?? '') : undefined),
        guardarConsentimientoNativo: (preferencias, analitica) => { if (tiene('guardarConsentimiento')) puente().guardarConsentimiento(preferencias, analitica); },
        tieneEscanerNativo: () => tiene('abrirEscaner'),
        abrirEscaner: () => puente().abrirEscaner(),
        vibrar,
        compartir,
        abrirEnlaceExterno,
        abrirEnOtraApp,
    };
}
