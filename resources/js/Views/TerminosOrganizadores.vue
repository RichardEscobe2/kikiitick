<script setup>
import { onMounted, ref } from 'vue';
import { ArrowLeft } from 'lucide-vue-next';
import TextoTerminos from '../Components/solicitud/TextoTerminos.vue';
import { useApi } from '../composables/useApi';

/** Términos y Condiciones y Contrato de Servicio para organizadores (RN-28): la versión vigente es la que se acepta al firmar. */
const version = ref('');
const api = useApi();
onMounted(async () => {
  try { version.value = (await api.get('/api/catalogos', { silencioso: true })).reglas?.terminos_version ?? ''; } catch { /* la versión es informativa */ }
});

</script>

<template>
  <article class="mx-auto w-full max-w-3xl space-y-6 px-4 py-10">
    <router-link to="/" class="btn-secondary px-4 py-2 text-sm"><ArrowLeft class="size-4" aria-hidden="true" /> Volver al inicio</router-link>
    <header>
      <h1 class="text-3xl font-black text-ink">Términos y Condiciones y Contrato de Servicio</h1>
      <p class="mt-1 text-sm text-ink-muted">Para organizadores de eventos<span v-if="version"> · versión {{ version }}</span></p>
    </header>
    <TextoTerminos />
    <p class="rounded-xl bg-surface-low p-4 text-xs text-ink-muted">Este texto es la versión operativa de los términos. Antes de operar en producción debe ser revisado por un asesor legal.</p>
  </article>
</template>
