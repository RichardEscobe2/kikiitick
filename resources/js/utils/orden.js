/** Respaldo si el servidor no informa el límite: la reserva de efectivo dura 12 h (`kikitick.efectivo_horas`). */
export const HORAS_EFECTIVO = 12;

export function vencimientoEfectivo(fechaVenta) {
    if (!fechaVenta) return null;
    const f = new Date(fechaVenta);

    return new Date(f.getTime() + HORAS_EFECTIVO * 3600 * 1000);
}

/**
 * Estado real de la orden a partir de `ventas.estatus_pago` y el método de pago.
 * pagada | pendiente_oxxo | pendiente | fallida | cancelada | reembolso | reembolsada | contracargo
 */
export function estadoOrden(orden) {
    switch (orden?.estatus_pago) {
        case 'pagado': return 'pagada';
        case 'pendiente': return orden.metodo_pago === 'oxxo' ? 'pendiente_oxxo' : 'pendiente';
        case 'cancelado': return 'cancelada';
        case 'reembolso_pendiente': return 'reembolso';
        case 'reembolsado': return 'reembolsada';
        case 'contracargo': return 'contracargo';
        default: return 'fallida';
    }
}
