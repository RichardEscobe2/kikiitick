import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const aMs = (v) => (v instanceof Date ? v.getTime() : typeof v === 'number' ? v : new Date(v).getTime());
const dos = (n) => String(n).padStart(2, '0');

/** Cuenta regresiva a una fecha (Date, ISO o ms). Un temporizador por instancia, limpiado al desmontar. */
export function useCountdown(hasta, { umbralUrgenteSeg = 60, onExpire = () => {} } = {}) {
    const ahora = ref(Date.now());
    let temporizador = null;
    let avisado = false;

    const restanteSeg = computed(() => Math.max(0, Math.ceil((aMs(hasta.value) - ahora.value) / 1000)));
    const expirado = computed(() => restanteSeg.value === 0);
    const urgente = computed(() => restanteSeg.value <= umbralUrgenteSeg);

    const avisarUnaVez = () => {
        if (expirado.value && !avisado) {
            avisado = true;
            onExpire();
        }
    };

    onMounted(() => {
        ahora.value = Date.now();
        temporizador = setInterval(() => { ahora.value = Date.now(); }, 1000);
        avisarUnaVez();
    });
    onBeforeUnmount(() => clearInterval(temporizador));
    watch(expirado, avisarUnaVez);

    /** "04:32" (o "01:05:09" si pasa de una hora). */
    const corto = computed(() => {
        const s = restanteSeg.value;
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);

        return h > 0 ? `${dos(h)}:${dos(m)}:${dos(s % 60)}` : `${dos(m)}:${dos(s % 60)}`;
    });

    /** "3 h 42 min", "12 min 05 s" o "45 s". */
    const largo = computed(() => {
        const s = restanteSeg.value;
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        if (h > 0) return `${h} h ${m} min`;
        if (m > 0) return `${m} min ${dos(s % 60)} s`;

        return `${s} s`;
    });

    return { restanteSeg, expirado, urgente, corto, largo };
}
