import { computed, reactive, ref } from 'vue';

/** Fecha de hoy en la zona local del navegador (YYYY-MM-DD). */
export const hoyISO = () => { const d = new Date(); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };

/** Diferencia = contado − esperado: positiva sobrante, negativa faltante. Redondeada a centavos. */
export const diferenciaDe = (contado, esperado) => (contado === null || contado === undefined || contado === '' ? null : Math.round((Number(contado) - Number(esperado)) * 100) / 100);

/**
 * Corte de caja del organizador (RF-31 / RN-29): consolidado del día por taquilla y cajero, captura del efectivo contado,
 * diferencia en vivo y cierre inmutable. Lo esperado lo recalcula SIEMPRE el servidor; aquí solo se muestra.
 */
export function useCorteCaja(api) {
    const fecha = ref(hoyISO());
    const dia = ref(null);
    const historial = ref({ data: [], total: 0 });
    const cargando = ref(true);
    const error = ref('');
    const aviso = ref('');
    const cerrando = ref(false);
    const contados = reactive({});     // "taquilla:cajero" -> number | null
    const notas = reactive({});
    const erroresCierre = reactive({});

    const clave = (t, c) => `${t}:${c}`;
    const cargar = async () => {
        error.value = '';
        try {
            const r = await api.get('/api/organizador/cortes-taquilla', { params: { fecha: fecha.value }, silencioso: true });
            dia.value = r.dia;
            historial.value = r.historial;
        } catch (e) {
            error.value = e.message;
        } finally {
            cargando.value = false;
        }
    };

    const diferencia = (t, c) => diferenciaDe(contados[clave(t.taquilla_id, c.vendedor_id)], c.efectivo);
    const esHoy = computed(() => fecha.value === hoyISO());
    const sinVentas = computed(() => !!dia.value && dia.value.taquillas.length === 0);

    /** Cierra el corte de una caja; el servidor recalcula y devuelve el registro inmutable. */
    const cerrar = async (t, c) => {
        const k = clave(t.taquilla_id, c.vendedor_id);
        delete erroresCierre[k];
        cerrando.value = true;
        aviso.value = '';
        try {
            await api.post('/api/organizador/cortes-taquilla', { fecha: fecha.value, taquilla_id: t.taquilla_id, vendedor_id: c.vendedor_id, efectivo_contado: Number(contados[k]), observaciones: notas[k]?.trim() || undefined }, { silencioso: true });
            aviso.value = `Corte de ${c.nombre} cerrado.`;
            await cargar();

            return true;
        } catch (e) {
            erroresCierre[k] = e.errores?.efectivo_contado?.[0] ?? e.message;

            return false;
        } finally {
            cerrando.value = false;
        }
    };

    return { fecha, dia, historial, cargando, error, aviso, cerrando, contados, notas, erroresCierre, clave, cargar, diferencia, esHoy, sinVentas, cerrar };
}
