import { onBeforeUnmount, onMounted, ref } from 'vue';

/** Estado de conexión del navegador (online/offline). Útil en POS y puerta, donde perder red importa. */
export function useOnline() {
    const enLinea = ref(typeof navigator === 'undefined' ? true : navigator.onLine);
    const alConectar = () => { enLinea.value = true; };
    const alDesconectar = () => { enLinea.value = false; };

    onMounted(() => {
        enLinea.value = navigator.onLine;
        window.addEventListener('online', alConectar);
        window.addEventListener('offline', alDesconectar);
    });
    onBeforeUnmount(() => {
        window.removeEventListener('online', alConectar);
        window.removeEventListener('offline', alDesconectar);
    });

    return { enLinea };
}
