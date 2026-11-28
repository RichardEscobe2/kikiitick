<script setup>
import Esqueleto from '../../../Components/ui/Esqueleto.vue';
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { CircleCheck, CircleX } from 'lucide-vue-next';
import EventoPasos from '../../../Components/organizador/EventoPasos.vue';
import { useApi } from '../../../composables/useApi';

const route = useRoute();
const router = useRouter();
const api = useApi();
const base = `/api/organizador/eventos/${route.params.id}`;

const lista = ref(null);
const cargando = ref(true);
const error = ref('');
const publicando = ref(false);

const cargar = async () => {
  try { lista.value = await api.get(`${base}/checklist`, { silencioso: true }); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
};
const publicar = async () => {
  error.value = '';
  publicando.value = true;
  try {
    await api.post(`${base}/publicar`, {}, { silencioso: true });
    router.push({ name: 'EventoPublicado', params: { id: route.params.id } });
  } catch (e) {
    error.value = e.errores?.publicacion?.join(' ') || e.message;
    await cargar();
  } finally {
    publicando.value = false;
  }
};
onMounted(cargar);
</script>

<template>
  <div class="mx-auto w-full max-w-3xl space-y-5">
    <header><h1 class="titulo-pagina text-2xl font-black text-ink">Publicación</h1><p class="titulo-pagina text-sm text-ink-muted">Verifica los requisitos antes de poner el evento a la venta.</p></header>
    <EventoPasos actual="publicacion" />

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>
    <Esqueleto v-if="cargando" tipo="detalle" texto="Revisando requisitos…" class="py-10 text-center text-sm text-ink-muted" />

    <section v-else-if="lista" class="card p-6" aria-labelledby="t-check">
      <h2 id="t-check" class="mb-3 text-sm font-bold text-ink">Lista de verificación</h2>
      <ul class="divide-y divide-line/50">
        <li v-for="i in lista.items" :key="i.clave" data-testid="item" :data-ok="i.ok" class="flex items-start gap-3 py-3">
          <CircleCheck v-if="i.ok" class="mt-0.5 size-5 shrink-0 text-cta dark:text-emerald-300" aria-hidden="true" />
          <CircleX v-else class="mt-0.5 size-5 shrink-0 text-danger dark:text-rose-300" aria-hidden="true" />
          <span class="text-sm"><span class="font-semibold text-ink">{{ i.titulo }}</span> <span class="sr-only">{{ i.ok ? '(cumplido)' : '(pendiente)' }}</span><span class="block text-ink-muted">{{ i.detalle }}</span></span>
        </li>
      </ul>
    </section>

    <div class="flex justify-between">
      <router-link :to="{ name: 'EventoZonas', params: { id: route.params.id } }" class="btn-ghost px-4 py-2 text-sm">Volver a zonas</router-link>
      <button type="button" data-testid="publicar" class="btn-cta px-6 py-2 text-sm" :disabled="!lista?.publicable || publicando" @click="publicar">{{ publicando ? 'Publicando…' : 'Publicar evento' }}</button>
    </div>
  </div>
</template>
