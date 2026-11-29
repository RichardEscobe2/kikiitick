/** Aviso sonoro corto generado en el navegador (sin archivos): agudo si es válido, grave doble si no. */
export function useSonido() {
    let contexto = null;

    const tono = (frecuencia, inicio, duracion) => {
        const osc = contexto.createOscillator();
        const volumen = contexto.createGain();
        osc.frequency.value = frecuencia;
        volumen.gain.setValueAtTime(0.18, contexto.currentTime + inicio);
        volumen.gain.exponentialRampToValueAtTime(0.001, contexto.currentTime + inicio + duracion);
        osc.connect(volumen).connect(contexto.destination);
        osc.start(contexto.currentTime + inicio);
        osc.stop(contexto.currentTime + inicio + duracion);
    };

    /** Debe llamarse tras un toque del usuario: los navegadores bloquean el audio sin él. */
    const preparar = () => {
        const Audio = window.AudioContext ?? window.webkitAudioContext;
        if (!contexto && Audio) contexto = new Audio();
        contexto?.resume?.();
    };

    const sonar = (correcto) => {
        if (!contexto) return;
        if (correcto) tono(1175, 0, 0.18);
        else { tono(220, 0, 0.18); tono(180, 0.22, 0.28); }
    };

    return { preparar, sonar };
}
