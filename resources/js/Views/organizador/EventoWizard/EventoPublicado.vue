<script setup>
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import QRCode from 'qrcode';
import { CircleCheck, Copy } from 'lucide-vue-next';

const route = useRoute();
const enlace = `${window.location.origin}/evento/${route.params.id}`;
const qr = ref('');
const copiado = ref(false);

const copiar = async () => {
  try { await navigator.clipboard.writeText(enlace); copiado.value = true; } catch { copiado.value = false; }
};
// El QR se dibuja en el navegador: el enlace no sale a ningún servicio externo.
onMounted(async () => {
  try { qr.value = await QRCode.toDataURL(enlace, { width: 320, margin: 1, color: { dark: '#1e1b4b', light: '#ffffff' } }); } catch { qr.value = ''; }
});
</script>

<template>
  <div class="mx-auto w-full max-w-xl space-y-5 text-center">
    <CircleCheck class="mx-auto size-12 text-cta dark:text-emerald-300" aria-hidden="true" />
    <h1 class="titulo-pagina text-2xl font-black text-ink">¡Tu evento ya está a la venta!</h1>
    <section class="card space-y-4 p-6">
      <div v-if="qr" class="mx-auto w-fit rounded-xl bg-white p-2"><img :src="qr" alt="Código QR con el enlace público del evento" class="size-48" /></div>
      <p class="break-all rounded-xl bg-surface-low p-3 font-mono text-sm text-ink" data-testid="enlace">{{ enlace }}</p>
      <button type="button" class="btn-ghost px-4 py-2 text-sm" @click="copiar"><Copy class="size-4" aria-hidden="true" /> {{ copiado ? 'Enlace copiado' : 'Copiar enlace' }}</button>
    </section>
    <div class="flex flex-wrap justify-center gap-3">
      <router-link :to="{ name: 'EventoLanding', params: { id: route.params.id } }" class="btn-primary px-4 py-2 text-sm">Ver página pública</router-link>
      <router-link :to="{ name: 'OrganizadorEventos' }" class="btn-ghost px-4 py-2 text-sm">Volver a eventos</router-link>
    </div>
  </div>
</template>
