const normalizar = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

/** ¿El texto buscado aparece en alguno de los campos? Sin distinguir acentos ni mayúsculas; vacío coincide con todo. */
export function coincide(texto, ...campos) {
    const q = normalizar(texto);

    return !q || campos.some((c) => normalizar(c).includes(q));
}
