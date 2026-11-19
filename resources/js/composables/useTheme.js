import { computed, ref, watch } from 'vue';

const CLAVE = 'kikiitick_tema';
const MODOS = ['claro', 'oscuro', 'sistema'];

// Estado de módulo: un solo tema para toda la app (mismo patrón que useAuth).
const modo = ref('claro');
const sistemaPrefiereOscuro = ref(false);
// Las pantallas heredadas (aún sin paleta oscura, Fase 4) piden modo claro: la preferencia del usuario se conserva.
const forzadoClaro = ref(false);
const quiereOscuro = computed(() => modo.value === 'oscuro' || (modo.value === 'sistema' && sistemaPrefiereOscuro.value));
const esOscuro = computed(() => quiereOscuro.value && !forzadoClaro.value);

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

    // Por defecto 'claro': las vistas heredadas todavía no tienen paleta oscura (se migran en la Fase 4).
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
        if (forzadoClaro.value) return; // nada que cambiar mientras la pantalla no soporta oscuro
        fijar(esOscuro.value ? 'claro' : 'oscuro');
    };

    /** true = esta pantalla solo se ve en claro (el router lo activa según `meta.claroForzado`). */
    const forzarClaro = (valor) => { forzadoClaro.value = Boolean(valor); };

    return { modo, esOscuro, forzadoClaro, fijar, alternar, forzarClaro };
}
