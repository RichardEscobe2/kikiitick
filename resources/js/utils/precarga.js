/**
 * Descarga por adelantado el código de las pantallas a las que es probable ir. Solo módulos: la disponibilidad y los
 * precios se piden siempre al abrir la pantalla.
 */
const PANTALLAS = {
    evento: () => import('../Views/EventoLanding.vue'),
    boletos: () => import('../Views/MisBoletos.vue'),
};
const pedidas = new Set();

export function precargar(nombre) {
    if (pedidas.has(nombre) || !PANTALLAS[nombre]) return;
    pedidas.add(nombre);
    PANTALLAS[nombre]().catch(() => pedidas.delete(nombre));
}

/** Cuando el navegador esté libre (y la persona no pida ahorrar datos). */
export function precargarEnReposo(...nombres) {
    if (typeof window === 'undefined' || navigator.connection?.saveData) return;
    const ejecutar = () => nombres.forEach(precargar);
    if (window.requestIdleCallback) window.requestIdleCallback(ejecutar, { timeout: 4000 });
    else setTimeout(ejecutar, 2000);
}
