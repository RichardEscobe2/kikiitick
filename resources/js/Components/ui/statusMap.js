/**
 * Un solo lugar para "qué estado se ve cómo". Etiquetas en español y un tono por significado
 * (ok / warn / danger / info / brand / neutral). El valor siempre se escribe con texto: el color nunca va solo.
 */
const MAPA = {
    solicitud: {
        pendiente_cotizacion: ['En revisión', 'info'],
        cotizada: ['Cotizada', 'brand'],
        en_espera_pago: ['En espera de pago', 'warn'],
        aprobada: ['Aprobada', 'ok'],
        rechazada: ['Rechazada', 'danger'],
    },
    organizador: {
        ninguno: ['Sin solicitud', 'neutral'],
        pendiente: ['Pendiente', 'warn'],
        aprobado: ['Aprobado', 'ok'],
        rechazado: ['Rechazado', 'danger'],
    },
    revision: {
        pendiente: ['Por revisar', 'warn'],
        aprobado: ['Aprobado', 'ok'],
        rechazado: ['Rechazado', 'danger'],
    },
    layout: {
        borrador: ['Borrador', 'neutral'],
        publicado: ['Publicado', 'ok'],
        archivado: ['Archivado', 'neutral'],
    },
    evento: {
        borrador: ['Borrador', 'neutral'],
        activo: ['En venta', 'ok'],
        finalizado: ['Finalizado', 'neutral'],
        cancelado: ['Cancelado', 'danger'],
    },
    venta: {
        pendiente: ['Pendiente', 'warn'],
        pagado: ['Pagada', 'ok'],
        fallido: ['Fallida', 'danger'],
        cancelado: ['Cancelada', 'neutral'],
        reembolso_pendiente: ['Reembolso en proceso', 'warn'],
        reembolsado: ['Reembolsada', 'neutral'],
        contracargo: ['Contracargo', 'danger'],
    },
    acceso: {
        pendiente: ['Vigente', 'brand'],
        validado: ['Validado', 'ok'],
        revocado: ['Revocado', 'danger'],
    },
    suscripcion: {
        activa: ['Activa', 'ok'],
        por_vencer: ['Por vencer', 'warn'],
        vencida: ['Vencida', 'danger'],
    },
    nivel: {
        INFO: ['Info', 'info'],
        WARN: ['Aviso', 'warn'],
        CRIT: ['Crítico', 'danger'],
    },
};

export function estadoDe(dominio, valor) {
    if (valor === null || valor === undefined || valor === '') return { label: '—', tono: 'neutral' };
    const [label, tono] = MAPA[dominio]?.[valor] ?? [String(valor), 'neutral'];

    return { label, tono };
}
