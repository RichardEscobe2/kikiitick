/** Resultados de POST /api/accesos/validar y cómo se presentan en la puerta (color + texto + icono: nunca solo color). */
export const ESTADOS_ACCESO = {
    valido: { etiqueta: 'Acceso válido', clases: 'bg-cta text-white', ok: true },
    ya_utilizado: { etiqueta: 'Ya escaneado', clases: 'bg-amber-700 text-white' },
    invalido: { etiqueta: 'Boleto inválido', clases: 'bg-danger text-white' },
    hash_invalido: { etiqueta: 'Boleto inválido', clases: 'bg-danger text-white' },
    revocado: { etiqueta: 'Boleto revocado', clases: 'bg-rose-900 text-white' },
    otro_evento: { etiqueta: 'Es de otro evento', clases: 'bg-brand-strong text-white' },
    no_pagado: { etiqueta: 'Compra sin pagar', clases: 'bg-amber-800 text-white' },
    evento_inactivo: { etiqueta: 'Evento no activo', clases: 'bg-night-2 text-white' },
    no_autorizado: { etiqueta: 'Sin permiso', clases: 'bg-night-2 text-white' },
};

export const estadoAcceso = (resultado) => ESTADOS_ACCESO[resultado] ?? { etiqueta: 'No se pudo validar', clases: 'bg-night-2 text-white' };
