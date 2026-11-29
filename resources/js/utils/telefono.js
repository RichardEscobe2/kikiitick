/** Teléfonos del perfil: 10 dígitos (México) o internacional con «+». El servidor es la autoridad (App\Support\Telefono). */
export const PATRON_TELEFONO_PERFIL = /^(\d{10}|\+[1-9]\d{7,14})$/;
export const MENSAJE_TELEFONO = 'El teléfono debe tener exactamente 10 dígitos, o empezar con + y el prefijo del país.';

/** Deja escribir solo dígitos y un «+» inicial: sin él, 10 dígitos; con él, hasta 15. */
export function sanearTelefonoPerfil(valor) {
    const texto = String(valor ?? '').trim();
    const digitos = texto.replace(/\D/g, '');

    return texto.startsWith('+') ? `+${digitos.slice(0, 15)}` : digitos.slice(0, 10);
}

/** E.164, o null si no es un número válido. */
export function normalizarTelefono(valor) {
    const v = String(valor ?? '').replace(/[\s().-]/g, '');
    if (/^\d{10}$/.test(v)) return `+52${v}`;

    return /^\+[1-9]\d{7,14}$/.test(v) ? v.replace(/^\+521(\d{10})$/, '+52$1') : null;
}

/** Como se escribe en el campo: un número mexicano se muestra con sus 10 dígitos. */
export const mostrarTelefono = (e164) => String(e164 ?? '').replace(/^\+52(?=\d{10}$)/, '');
