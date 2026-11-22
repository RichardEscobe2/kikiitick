import { computed, ref } from 'vue';

/** «Mis ventas de hoy» del cajero (RF-30): solo lectura. El servidor acota todo al usuario autenticado. */
export function useVentasHoy(api) {
    const resumen = ref(null);
    const cargando = ref(true);
    const error = ref('');

    const actualizar = async () => {
        error.value = '';
        try { resumen.value = await api.get('/api/pos/mis-ventas-hoy', { silencioso: true }); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
    };
    const vacio = computed(() => !!resumen.value && resumen.value.ordenes === 0);
    // Si el servidor dijera que no cuadra, se muestra el aviso: nunca se oculta una discrepancia contable.
    const cuadra = computed(() => resumen.value?.cuadra !== false);

    return { resumen, cargando, error, vacio, cuadra, actualizar };
}
