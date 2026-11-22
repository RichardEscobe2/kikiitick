/**
 * Plano de un recinto (matriz de celdas). Réplica en JS de LayoutGeneratorService y LayoutRecintoService::validar:
 * el solicitante ve el aforo y los errores en vivo, pero el backend sigue siendo quien decide.
 */
export const MAX_FILAS_ASIENTOS = 26;
export const MAX_COLUMNAS = 40;
export const MAX_FILAS_GRID = 40;
export const TIPOS_CELDA = ['asiento', 'pasillo', 'escenario', 'vacio'];

export function generarPlano({ tipo, filas, asientosPorFila, pasillos = [] }) {
    if (!['frontal', 'centro'].includes(tipo)) throw new Error(`Tipo de escenario no soportado: ${tipo}.`);
    if (!Number.isInteger(filas) || filas < 1 || filas > MAX_FILAS_ASIENTOS) throw new Error(`Las filas deben estar entre 1 y ${MAX_FILAS_ASIENTOS}.`);
    if (!Number.isInteger(asientosPorFila) || asientosPorFila < 1) throw new Error('Debe haber al menos 1 asiento por fila.');
    if (tipo === 'centro' && (filas < 3 || asientosPorFila < 3)) throw new Error('La arena 360° requiere al menos 3 filas y 3 asientos por fila.');

    const slots = [...new Set(pasillos.map(Number))].sort((a, b) => a - b);
    const columnas = asientosPorFila + slots.length;
    if (columnas > MAX_COLUMNAS) throw new Error(`El plano no puede tener más de ${MAX_COLUMNAS} columnas (asientos + pasillos).`);
    for (const s of slots) if (s < 1 || s > columnas) throw new Error(`La posición de pasillo ${s} está fuera del plano (1–${columnas}).`);
    const esPasillo = new Set(slots.map((s) => s - 1));

    const celdas = [];
    if (tipo === 'frontal') {
        const ini = Math.floor(columnas / 4);
        const fin = columnas - ini;
        for (let c = 0; c < columnas; c++) celdas.push({ fila: 0, columna: c, tipo: c >= ini && c < fin ? 'escenario' : 'vacio' });
        for (let f = 1; f <= filas; f++) for (let c = 0; c < columnas; c++) celdas.push({ fila: f, columna: c, tipo: esPasillo.has(c) ? 'pasillo' : 'asiento' });

        return { filas: filas + 1, columnas, tipo_escenario: 'frontal', celdas };
    }

    const alto = Math.max(1, Math.floor(filas / 3));
    const ancho = Math.max(1, Math.floor(asientosPorFila / 3));
    const top = Math.floor((filas - alto) / 2);
    const left = Math.floor((columnas - ancho) / 2);
    for (let f = 0; f < filas; f++) {
        for (let c = 0; c < columnas; c++) {
            const enEscenario = f >= top && f < top + alto && c >= left && c < left + ancho;
            celdas.push({ fila: f, columna: c, tipo: enEscenario ? 'escenario' : esPasillo.has(c) ? 'pasillo' : 'asiento' });
        }
    }

    return { filas, columnas, tipo_escenario: 'centro', celdas };
}

export function contarCeldas(celdas) {
    const t = { asiento: 0, pasillo: 0, escenario: 0, vacio: 0 };
    for (const c of celdas) t[c.tipo] = (t[c.tipo] ?? 0) + 1;

    return t;
}

export const celdaEn = (plano, fila, columna) => plano.celdas.find((c) => c.fila === fila && c.columna === columna);

/** @returns {string[]} errores (vacío = válido) */
export function validarPlano({ filas, columnas, celdas, capacidad }) {
    if (filas < 1 || filas > MAX_FILAS_GRID || columnas < 1 || columnas > MAX_COLUMNAS) {
        return [`Las dimensiones del plano están fuera de rango (máx. ${MAX_FILAS_GRID} filas × ${MAX_COLUMNAS} columnas).`];
    }
    const vistas = new Set(celdas.map((c) => `${c.fila}:${c.columna}`));
    if (celdas.length !== filas * columnas || vistas.size !== celdas.length) {
        return ['El plano debe traer exactamente una celda por posición (sin faltantes ni duplicadas).'];
    }

    const errores = [];
    const t = contarCeldas(celdas);
    if (t.escenario < 1) errores.push('Debes pintar al menos una celda de escenario.');
    if (t.asiento < 1) errores.push('Debes pintar al menos un asiento.');
    if (t.asiento > capacidad) errores.push(`El plano tiene ${t.asiento} asientos y supera el aforo máximo del recinto (${capacidad}).`);
    const filasConAsientos = new Set(celdas.filter((c) => c.tipo === 'asiento').map((c) => c.fila)).size;
    if (filasConAsientos > MAX_FILAS_ASIENTOS) errores.push(`Solo se pueden rotular hasta ${MAX_FILAS_ASIENTOS} filas con asientos (A–Z).`);

    return errores;
}

/**
 * «Ajustar al aforo»: convierte en `vacio` los últimos asientos (de la última fila hacia atrás, de derecha a
 * izquierda) hasta que queden `maximo`. Conserva filas, columnas, pasillos y escenario. Devuelve celdas nuevas.
 */
export function recortarAsientos(celdas, maximo) {
    let sobran = contarCeldas(celdas).asiento - Math.max(0, maximo);
    const nuevas = celdas.map((c) => ({ ...c }));
    for (let i = nuevas.length - 1; i >= 0 && sobran > 0; i--) {
        if (nuevas[i].tipo === 'asiento') { nuevas[i].tipo = 'vacio'; sobran--; }
    }

    return nuevas;
}

/** Dimensiones iniciales sugeridas para un aforo: filas de hasta 20 asientos, dentro de los límites del generador. */
export function sugerirDimensiones(aforo) {
    const asientosPorFila = Math.max(1, Math.min(20, aforo));
    const filas = Math.min(MAX_FILAS_ASIENTOS, Math.max(1, Math.ceil(aforo / asientosPorFila)));

    return { filas, asientosPorFila: filas === MAX_FILAS_ASIENTOS ? Math.min(MAX_COLUMNAS, Math.ceil(aforo / filas)) : asientosPorFila };
}
