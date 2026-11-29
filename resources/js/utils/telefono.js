/** Teléfonos del perfil: país (lada) + número local, guardados en E.164. El servidor es la autoridad (App\Support\Telefono). */
export const PAISES = [
    { iso: 'MX', nombre: 'México', bandera: '🇲🇽', lada: '+52', minimo: 10, maximo: 10 },
    { iso: 'US', nombre: 'Estados Unidos', bandera: '🇺🇸', lada: '+1', minimo: 10, maximo: 10 },
    { iso: 'CO', nombre: 'Colombia', bandera: '🇨🇴', lada: '+57', minimo: 10, maximo: 10 },
    { iso: 'AR', nombre: 'Argentina', bandera: '🇦🇷', lada: '+54', minimo: 10, maximo: 11 },
    { iso: 'ES', nombre: 'España', bandera: '🇪🇸', lada: '+34', minimo: 9, maximo: 9 },
    { iso: 'CL', nombre: 'Chile', bandera: '🇨🇱', lada: '+56', minimo: 9, maximo: 9 },
    { iso: 'PE', nombre: 'Perú', bandera: '🇵🇪', lada: '+51', minimo: 9, maximo: 9 },
];
/** Para un número ya guardado de otro país: se escribe completo, con su prefijo. */
export const OTRO_PAIS = { iso: 'OTRO', nombre: 'Otro país', bandera: '🌐', lada: '+', minimo: 8, maximo: 15 };

export const paisPorIso = (iso) => PAISES.find((p) => p.iso === iso) ?? OTRO_PAIS;

/** E.164, o null si no es un número válido. Sin «+», 10 dígitos son de México. */
export function normalizarTelefono(valor) {
    let v = String(valor ?? '').replace(/[\s().-]/g, '');
    if (/^\d{10}$/.test(v)) return `+52${v}`;
    v = v.replace(/^\+521(\d{10})$/, '+52$1');
    if (!/^\+[1-9]\d{7,14}$/.test(v) || (v.startsWith('+52') && !/^\+52\d{10}$/.test(v))) return null;

    return v;
}

/** Separa un valor (guardado o a medio escribir) en país y número local. */
export function separarTelefono(valor) {
    let v = String(valor ?? '').replace(/[^\d+]/g, '');
    if (v === '') return { iso: 'MX', local: '' };
    if (!v.startsWith('+')) return { iso: 'MX', local: v };
    v = v.replace(/^\+521(\d{10})$/, '+52$1');
    const pais = PAISES.find((p) => v.startsWith(p.lada));

    return pais ? { iso: pais.iso, local: v.slice(pais.lada.length) } : { iso: 'OTRO', local: v.slice(1) };
}

export const unirTelefono = (iso, local) => (local ? `${paisPorIso(iso).lada}${local}` : '');

/** Mensaje de error del campo, o '' si está vacío o completo. */
export function errorTelefono(valor) {
    if (!valor) return '';
    const { iso, local } = separarTelefono(valor);
    const pais = paisPorIso(iso);
    if (local.length >= pais.minimo && local.length <= pais.maximo && normalizarTelefono(unirTelefono(iso, local))) return '';
    if (iso === 'OTRO') return 'Escribe el número completo, con el prefijo de su país (de 8 a 15 dígitos).';
    const cuantos = pais.minimo === pais.maximo ? `exactamente ${pais.minimo}` : `${pais.minimo} u ${pais.maximo}`;

    return `El teléfono de ${pais.nombre} debe tener ${cuantos} dígitos, sin el ${pais.lada}.`;
}

/** «+52 5512345678»: la lada separada del número. */
export function formatearTelefono(e164) {
    const { iso, local } = separarTelefono(e164);
    if (!local) return '';

    return iso === 'OTRO' ? `+${local}` : `${paisPorIso(iso).lada} ${local}`;
}
