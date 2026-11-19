const hexA = (hex) => {
    const m = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(hex ?? '').trim());
    if (!m) return null;
    const h = m[1].length === 3 ? [...m[1]].map((c) => c + c).join('') : m[1];

    return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
};

const luminancia = ([r, g, b]) => {
    const f = (v) => { const c = v / 255; return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; };

    return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
};

/** Relación de contraste WCAG entre dos colores hex. */
export function contraste(a, b) {
    const [x, y] = [hexA(a), hexA(b)].map((c) => (c ? luminancia(c) : 1));
    const [claro, oscuro] = x > y ? [x, y] : [y, x];

    return (claro + 0.05) / (oscuro + 0.05);
}

/** Blanco o casi negro, el que más contraste dé sobre `fondo` (el color de una zona lo elige el organizador). */
export function colorTexto(fondo) {
    if (!hexA(fondo)) return '#ffffff';
    // Se prefiere blanco, luego casi negro; el negro puro solo si ninguno llega a AA (p. ej. el violeta #A855F7).
    return ['#ffffff', '#111827', '#000000'].find((c) => contraste(c, fondo) >= 4.5) ?? '#000000';
}
