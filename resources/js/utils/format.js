import { ZONA, partesNegocio } from './zona';

const peso = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
const pesoEntero = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', minimumFractionDigits: 0, maximumFractionDigits: 0 });

/** "$1,234.50". Un valor vacío o no numérico se muestra como "—" (nunca "NaN"). */
export function formatMxn(valor, { sinCentavos = false } = {}) {
    if (valor === null || valor === undefined || valor === '') return '—';
    const n = Number(valor);
    if (!Number.isFinite(n)) return '—';

    return (sinCentavos ? pesoEntero : peso).format(n);
}

export function formatBytes(bytes) {
    if (!Number.isFinite(bytes)) return '';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

const esFecha = (f) => { const d = f ? new Date(f) : null; return d && !Number.isNaN(d.getTime()) ? d : null; };
const sinPunto = (s) => s.replace(/\./g, '').replace(/ de /g, ' ');

/** "Sáb 12 dic · 20:00 hrs" (hora del negocio). Vacío si la fecha no es válida. */
export function formatFechaHora(f) {
    const d = esFecha(f);
    if (!d) return '';
    const dia = sinPunto(d.toLocaleDateString('es-MX', { timeZone: ZONA, weekday: 'short', day: 'numeric', month: 'short' }));
    const hora = d.toLocaleTimeString('es-MX', { timeZone: ZONA, hour: '2-digit', minute: '2-digit', hour12: false });

    return `${dia.charAt(0).toUpperCase()}${dia.slice(1)} · ${hora} hrs`;
}

/** { mes: 'dic', dia: 12 } para la insignia de fecha de las tarjetas; null si no es válida. */
export function formatFechaCorta(f) {
    const d = esFecha(f);

    return d ? { mes: sinPunto(d.toLocaleString('es-MX', { timeZone: ZONA, month: 'short' })), dia: Number(partesNegocio(d).dia) } : null;
}

/** Hora de apertura de puertas ("18:30") = inicio − minutos; null si falta alguno de los datos. */
export function horaApertura(f, minutosAntes) {
    const d = esFecha(f);
    if (!d || minutosAntes === null || minutosAntes === undefined || minutosAntes === '') return null;

    return new Date(d.getTime() - Number(minutosAntes) * 60000).toLocaleTimeString('es-MX', { timeZone: ZONA, hour: '2-digit', minute: '2-digit', hour12: false });
}

/** "2 h 20 min", "90 min", "3 h". Vacío si no hay duración. */
export function formatDuracion(minutos) {
    const m = Number(minutos);
    if (!Number.isFinite(m) || m <= 0) return '';
    const h = Math.floor(m / 60);
    const r = m % 60;

    return h === 0 ? `${r} min` : r === 0 ? `${h} h` : `${h} h ${r} min`;
}
