/** Un evento se considera pasado cuando empezó hace más de 6 h (no hay hora de término en el modelo). */
export const HORAS_EVENTO_EN_CURSO = 6;

export const ESTATUS_DEVUELTOS = ['reembolso_pendiente', 'reembolsado', 'contracargo'];

/** Clasifica las órdenes de «Mis boletos» en pendientes de pago, próximas y pasadas (más reciente primero en pasadas). */
export function clasificarOrdenes(ordenes, ahora = Date.now()) {
    const limite = ahora - HORAS_EVENTO_EN_CURSO * 3600 * 1000;
    const hora = (o) => new Date(o.evento?.fecha_hora ?? 0).getTime();
    const pendientes = ordenes.filter((o) => o.estatus_pago === 'pendiente');
    const pagadas = ordenes.filter((o) => o.estatus_pago === 'pagado');

    return {
        pendientes,
        devueltas: ordenes.filter((o) => ESTATUS_DEVUELTOS.includes(o.estatus_pago)),
        proximas: pagadas.filter((o) => hora(o) >= limite).sort((a, b) => hora(a) - hora(b)),
        pasadas: pagadas.filter((o) => hora(o) < limite).sort((a, b) => hora(b) - hora(a)),
    };
}

/** Resumen para la cabecera: boletos aún utilizables (no usados ni revocados) y el próximo evento. */
export function resumenBoletos(proximas) {
    const activos = proximas.reduce((n, o) => n + o.boletos.filter((b) => b.estatus === 'pendiente').length, 0);

    return { activos, proximo: proximas[0]?.evento ?? null };
}
