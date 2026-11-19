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
