import { computed, ref, watch } from 'vue';

const CLAVE = 'kikiitick_tema';
const MODOS = ['claro', 'oscuro', 'sistema'];

// Estado de módulo: un solo tema para toda la app (mismo patrón que useAuth).
const modo = ref('claro');
const sistemaPrefiereOscuro = ref(false);
const quiereOscuro = computed(() => modo.value === 'oscuro' || (modo.value === 'sistema' && sistemaPrefiereOscuro.value));
const esOscuro = quiereOscuro;

let iniciado = false;

function leerGuardado() {
    try {
        const v = localStorage.getItem(CLAVE);
        return MODOS.includes(v) ? v : 'claro';
    } catch {
        return 'claro';
    }
}

function aplicar(oscuro) {
    const raiz = document.documentElement;
    raiz.classList.toggle('dark', oscuro);
    raiz.style.colorScheme = oscuro ? 'dark' : 'light';
}

function iniciar() {
    if (iniciado) return;
    iniciado = true;

    // Por defecto 'claro'; la preferencia guardada (o la del sistema) la aplica App.vue al arrancar.
    modo.value = leerGuardado();

    const mq = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    if (mq) {
        sistemaPrefiereOscuro.value = mq.matches;
        mq.addEventListener('change', (e) => { sistemaPrefiereOscuro.value = e.matches; });
    }

    watch(esOscuro, aplicar, { immediate: true, flush: 'sync' });
}

export function useTheme() {
    iniciar();

    const fijar = (nuevo) => {
        if (!MODOS.includes(nuevo)) return;
        modo.value = nuevo;
        try {
            localStorage.setItem(CLAVE, nuevo);
        } catch {
            // Sin almacenamiento (modo privado o bloqueado): el tema sigue funcionando en esta sesión.
        }
    };

    /** Invierte lo que se está viendo ahora, incluso si el modo era "sistema". */
    const alternar = () => {
        fijar(esOscuro.value ? 'claro' : 'oscuro');
    };

    return { modo, esOscuro, fijar, alternar };
}
