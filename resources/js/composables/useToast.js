import { ref } from 'vue';

const DURACION = { exito: 4000, info: 5000, aviso: 6000, error: 8000 };
const MAXIMO = 4;

const toasts = ref([]);
const temporizadores = new Map();
let secuencia = 0;

function programar(id, duracion) {
    clearTimeout(temporizadores.get(id));
    if (duracion > 0) temporizadores.set(id, setTimeout(() => quitar(id), duracion));
}

function quitar(id) {
    clearTimeout(temporizadores.get(id));
    temporizadores.delete(id);
    toasts.value = toasts.value.filter((t) => t.id !== id);
}

function limpiar() {
    temporizadores.forEach((t) => clearTimeout(t));
    temporizadores.clear();
    toasts.value = [];
}

function agregar(tipo, mensaje, { titulo = null, duracion = DURACION[tipo] } = {}) {
    // El mismo aviso no se apila: se refresca el existente.
    const repetido = toasts.value.find((t) => t.tipo === tipo && t.mensaje === mensaje);
    if (repetido) {
        programar(repetido.id, duracion);
        return repetido.id;
    }

    const id = ++secuencia;
    toasts.value = [...toasts.value, { id, tipo, mensaje, titulo }].slice(-MAXIMO);
    // Los que se descartaron por el límite ya no necesitan su temporizador.
    temporizadores.forEach((_, tid) => { if (!toasts.value.some((t) => t.id === tid)) { clearTimeout(temporizadores.get(tid)); temporizadores.delete(tid); } });
    programar(id, duracion);

    return id;
}

export function useToast() {
    return {
        toasts,
        quitar,
        limpiar,
        exito: (m, o) => agregar('exito', m, o),
        error: (m, o) => agregar('error', m, o),
        aviso: (m, o) => agregar('aviso', m, o),
        info: (m, o) => agregar('info', m, o),
    };
}
