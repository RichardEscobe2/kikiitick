<script setup>
import { onMounted, ref } from 'vue';
import { ArrowLeft } from 'lucide-vue-next';
import TextoTerminos from '../Components/solicitud/TextoTerminos.vue';
import { useApi } from '../composables/useApi';
import { AVISO_REVISION_LEGAL } from '../utils/textosLegales';

/** Página legal pública y limpia (se abre en pestaña nueva para no perder el avance de un formulario). */
defineProps({
  titulo: { type: String, required: true },
  subtitulo: { type: String, default: '' },
  secciones: { type: Array, required: true },
  /** Muestra la versión vigente de los términos B2B (`/api/catalogos`). */
  conVersion: { type: Boolean, default: false },
  /** Encabeza con el contacto del responsable (aviso de privacidad). */
  conContacto: { type: Boolean, default: false },
});
const contacto = ref(null);
const version = ref('');
const api = useApi();
onMounted(async () => {
  try {
    const c = await api.get('/api/catalogos', { silencioso: true });
    version.value = c.reglas?.terminos_version ?? '';
    contacto.value = c.privacidad ?? null;
  } catch { /* la versión y el contacto son informativos */ }
});
</script>

<template>
  <article class="mx-auto w-full max-w-3xl space-y-6 px-4 py-10">
    <router-link to="/" class="btn-secondary px-4 py-2 text-sm"><ArrowLeft class="size-4" aria-hidden="true" /> Volver al inicio</router-link>
    <header>
      <h1 class="text-3xl font-black text-ink">{{ titulo }}</h1>
      <p v-if="subtitulo || (conVersion && version)" class="mt-1 text-sm text-ink-muted">{{ subtitulo }}<span v-if="conVersion && version"> · versión {{ version }}</span></p>
    </header>
    <dl v-if="conContacto" class="card space-y-2 p-4 text-sm" data-testid="contacto-privacidad">
      <div v-for="[etiqueta, valor] in [['Responsable', contacto?.responsable], ['Domicilio', contacto?.domicilio], ['Correo de privacidad', contacto?.correo]]" :key="etiqueta" class="min-w-0">
        <dt class="text-xs font-semibold text-ink-muted">{{ etiqueta }}</dt>
        <dd class="break-words font-semibold text-ink">{{ valor || 'Pendiente de publicar' }}</dd>
      </div>
    </dl>
    <TextoTerminos :secciones="secciones" />
    <p class="rounded-xl bg-surface-low p-4 text-xs text-ink-muted">{{ AVISO_REVISION_LEGAL }}</p>
  </article>
</template>
