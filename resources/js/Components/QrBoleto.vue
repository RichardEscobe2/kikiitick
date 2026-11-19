<script setup>
import { ref, watch } from 'vue';
import QRCode from 'qrcode';

const props = defineProps({
  /** Token HMAC real del boleto (Acceso.token_qr). Se dibuja en el navegador; nunca sale a servicios externos. */
  token: { type: String, required: true },
  etiqueta: { type: String, required: true },
  tamano: { type: Number, default: 160 },
});

const src = ref('');
const fallo = ref(false);

// El QR siempre va oscuro sobre blanco (también en modo oscuro): así lo leen los escáneres.
watch(() => props.token, async (token) => {
  src.value = '';
  fallo.value = false;
  try {
    src.value = await QRCode.toDataURL(token, { width: props.tamano * 2, margin: 1, color: { dark: '#1e1b4b', light: '#ffffff' } });
  } catch {
    fallo.value = true;
  }
}, { immediate: true });
</script>

<template>
  <div class="shrink-0 rounded-xl bg-white p-1.5" :style="{ width: `${tamano}px`, height: `${tamano}px` }">
    <img v-if="src" :src="src" :alt="`Código QR del boleto ${etiqueta}`" class="size-full" />
    <p v-else-if="fallo" role="alert" class="flex size-full items-center justify-center text-center text-xs font-semibold text-gray-700">No pudimos dibujar el QR. Muestra el folio {{ etiqueta }}.</p>
    <div v-else class="size-full animate-pulse rounded-lg bg-gray-200" role="status" aria-label="Generando código QR" />
  </div>
</template>
