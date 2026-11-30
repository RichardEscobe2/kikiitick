/**
 * Zona horaria del negocio (espejo de `kikitick.zona_horaria` en el servidor). Las horas de funciones, ventas y cortes se
 * muestran SIEMPRE en esta zona: no dependen del reloj del teléfono ni del navegador de quien mira.
 */
export const ZONA = 'America/Mexico_City';

const partes = new Intl.DateTimeFormat('en-CA', {
    timeZone: ZONA, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
});

/** { anio, mes, dia, hora, minuto } (texto, con ceros) de un instante visto en la zona del negocio. */
export function partesNegocio(fecha) {
    const p = Object.fromEntries(partes.formatToParts(new Date(fecha)).map((x) => [x.type, x.value]));

    return { anio: p.year, mes: p.month, dia: p.day, hora: p.hour, minuto: p.minute };
}

/** «2026-12-05»: el día del negocio en un instante (por defecto, hoy). */
export function diaNegocio(fecha = new Date()) {
    const p = partesNegocio(fecha);

    return `${p.anio}-${p.mes}-${p.dia}`;
}

/** Valor para un `<input type="datetime-local">`: la hora de pared del recinto. Vacío si no hay fecha válida. */
export function aCampoLocal(fecha) {
    if (!fecha || Number.isNaN(new Date(fecha).getTime())) return '';
    const p = partesNegocio(fecha);

    return `${p.anio}-${p.mes}-${p.dia}T${p.hora}:${p.minuto}`;
}
