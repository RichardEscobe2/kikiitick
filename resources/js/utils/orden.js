/** La ficha/reserva de efectivo dura 24 h desde que se crea la orden (CompraService::HORAS_RESERVA_EFECTIVO). */
export const HORAS_EFECTIVO = 24;

export function vencimientoEfectivo(fechaVenta) {
    if (!fechaVenta) return null;
    const f = new Date(fechaVenta);

    return new Date(f.getTime() + HORAS_EFECTIVO * 3600 * 1000);
}

/**
 * Estado real de la orden a partir de `ventas.estatus_pago` y el método de pago.
 * pagada | pendiente_oxxo | pendiente | fallida | cancelada
 */
export function estadoOrden(orden) {
    switch (orden?.estatus_pago) {
        case 'pagado': return 'pagada';
        case 'pendiente': return orden.metodo_pago === 'oxxo' ? 'pendiente_oxxo' : 'pendiente';
        case 'cancelado': return 'cancelada';
        default: return 'fallida';
    }
}
