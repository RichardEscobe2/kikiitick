/** Mismas reglas que el backend (SubirDocumentoRequest): PDF, JPG o PNG de hasta 5 MB. */
export const EXTENSIONES_DOCUMENTO = ['pdf', 'jpg', 'jpeg', 'png'];
export const MAX_MB_DOCUMENTO = 5;
export const ACCEPT_DOCUMENTO = EXTENSIONES_DOCUMENTO.map((e) => `.${e}`).join(',');

/** @returns {string|null} el motivo del rechazo o null si el archivo es válido */
export function validarArchivo(archivo, { maxMb = MAX_MB_DOCUMENTO } = {}) {
    const extension = archivo.name.includes('.') ? archivo.name.split('.').pop().toLowerCase() : '';
    if (!EXTENSIONES_DOCUMENTO.includes(extension)) return 'El archivo debe ser PDF, JPG o PNG.';
    if (archivo.size === 0) return 'El archivo está vacío.';
    if (archivo.size > maxMb * 1024 * 1024) return `El archivo no puede pesar más de ${maxMb} MB.`;

    return null;
}
