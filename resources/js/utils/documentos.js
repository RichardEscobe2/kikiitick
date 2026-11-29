/** Mismas reglas que el backend (SubirDocumentoRequest): PDF, JPG o PNG de hasta 10 MB. */
export const EXTENSIONES_DOCUMENTO = ['pdf', 'jpg', 'jpeg', 'png'];
export const MAX_MB_DOCUMENTO = 10;
export const ACCEPT_DOCUMENTO = EXTENSIONES_DOCUMENTO.map((e) => `.${e}`).join(',');

/** @returns {string|null} el motivo del rechazo o null si el archivo es válido */
export function validarArchivo(archivo, { maxMb = MAX_MB_DOCUMENTO } = {}) {
    const extension = archivo.name.includes('.') ? archivo.name.split('.').pop().toLowerCase() : '';
    if (!EXTENSIONES_DOCUMENTO.includes(extension)) return 'El archivo debe ser PDF, JPG o PNG.';
    if (archivo.size === 0) return 'El archivo está vacío.';
    if (archivo.size > maxMb * 1024 * 1024) return `El archivo no puede pesar más de ${maxMb} MB.`;

    return null;
}

/** Mensaje que explica por qué el servidor no aceptó un archivo: primero el del campo, luego el general. */
export const motivoDeSubida = (e) => e?.errores?.archivo?.[0] ?? e?.errores?.tipo?.[0] ?? e?.message ?? 'No se pudo subir el archivo.';

/** Sube un documento de una solicitud; `alAvanzar` recibe el porcentaje enviado. */
export function subirDocumentoSolicitud(api, solicitudId, tipo, archivo, alAvanzar) {
    const fd = new FormData();
    fd.append('tipo', tipo);
    fd.append('archivo', archivo);

    return api.post(`/api/solicitudes-organizador/${solicitudId}/documentos`, fd, {
        silencioso: true,
        onUploadProgress: (p) => { if (p?.total) alAvanzar?.(Math.round((p.loaded / p.total) * 100)); },
    });
}
