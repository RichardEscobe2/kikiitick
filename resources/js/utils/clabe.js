/**
 * CLABE interbancaria: 18 dígitos y un dígito verificador (pesos 3-7-1, Banxico). Misma lógica que
 * `App\Rules\ClabeInterbancaria` en el servidor, que es la autoridad.
 */
const PESOS = [3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7];

export const soloDigitos = (v) => String(v ?? '').replace(/\D/g, '').slice(0, 18);

export function esClabeValida(valor) {
    const clabe = String(valor ?? '').replace(/\s+/g, '');
    if (!/^\d{18}$/.test(clabe)) return false;
    const suma = PESOS.reduce((a, peso, i) => a + ((Number(clabe[i]) * peso) % 10), 0);

    return (10 - (suma % 10)) % 10 === Number(clabe[17]);
}

/** `012 180 00123456789 9`: banco, plaza, cuenta y verificador. Si faltan dígitos agrupa lo que haya. */
export function formatearClabe(valor) {
    const d = soloDigitos(valor);

    return [d.slice(0, 3), d.slice(3, 6), d.slice(6, 17), d.slice(17)].filter(Boolean).join(' ');
}

/** Banco sugerido por los 3 primeros dígitos (`bancos` = [{ clave, descripcion }] de `/api/catalogos`). */
export function bancoPorClabe(valor, bancos = []) {
    const prefijo = soloDigitos(valor).slice(0, 3);

    return prefijo.length === 3 ? (bancos.find((b) => b.clave === prefijo)?.descripcion ?? '') : '';
}
