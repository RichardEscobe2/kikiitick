<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { ImageUp, Link2, Trash2 } from 'lucide-vue-next';

/**
 * Portada del evento: «Subir archivo» o «Usar enlace», con vista previa inmediata (RF-28).
 * v-model = { modo: 'archivo'|'url', archivo: File|null, url: string }. El cliente valida tipo y 5 MB ANTES de enviar;
 * el servidor sigue siendo la autoridad (reprocesa la imagen y valida su contenido real).
 */
const MAX_MB = 5;
const TIPOS = ['image/png', 'image/jpeg', 'image/webp'];
const modelo = defineModel({ type: Object, required: true });
defineProps({ error: { type: String, default: '' } });

const id = `img-${Math.random().toString(36).slice(2, 8)}`;
const errorLocal = ref('');
const arrastrando = ref(false);
const urlPrevia = ref('');
const fallaEnlace = ref(false);

const cambiarModo = (modo) => { modelo.value = { ...modelo.value, modo }; errorLocal.value = ''; };
const liberar = () => { if (urlPrevia.value) URL.revokeObjectURL(urlPrevia.value); urlPrevia.value = ''; };

const recibir = (archivo) => {
  if (!archivo) return;
  if (!TIPOS.includes(archivo.type)) { errorLocal.value = 'Usa una imagen PNG, JPG o WebP.'; return; }
  if (archivo.size > MAX_MB * 1024 * 1024) { errorLocal.value = `La imagen no puede pesar más de ${MAX_MB} MB.`; return; }
  errorLocal.value = '';
  modelo.value = { ...modelo.value, archivo, url: '' };
};
const quitar = () => { errorLocal.value = ''; modelo.value = { ...modelo.value, archivo: null }; };
const alSoltar = (e) => { arrastrando.value = false; recibir(e.dataTransfer?.files?.[0]); };

// Vista previa del archivo (se revoca al cambiar y al desmontar) o del enlace.
watch(() => modelo.value.archivo, (a) => { liberar(); if (a) urlPrevia.value = URL.createObjectURL(a); }, { immediate: true });
watch(() => modelo.value.url, () => { fallaEnlace.value = false; });
onBeforeUnmount(liberar);

const previa = computed(() => (modelo.value.modo === 'archivo' ? urlPrevia.value : modelo.value.url?.trim() || ''));
const enModoArchivo = computed(() => modelo.value.modo === 'archivo');
</script>

<template>
  <div class="space-y-3" data-testid="imagen-evento">
    <div role="tablist" aria-label="Origen de la imagen" class="inline-flex rounded-xl border border-line p-1">
      <button v-for="t in [['archivo', 'Subir archivo', ImageUp], ['url', 'Usar enlace', Link2]]" :id="`${id}-tab-${t[0]}`" :key="t[0]" type="button" role="tab" :data-testid="`tab-${t[0]}`" :aria-selected="modelo.modo === t[0]" :aria-controls="`${id}-panel`"
        :class="['inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold', modelo.modo === t[0] ? 'bg-brand text-white' : 'text-ink-muted hover:text-ink']" @click="cambiarModo(t[0])">
        <component :is="t[2]" class="size-4" aria-hidden="true" /> {{ t[1] }}
      </button>
    </div>

    <div :id="`${id}-panel`" role="tabpanel" :aria-labelledby="`${id}-tab-${modelo.modo}`" class="space-y-3">
      <template v-if="enModoArchivo">
        <label :for="id" :class="['flex cursor-pointer flex-col items-center gap-1 rounded-xl border-2 border-dashed p-5 text-center text-sm', arrastrando ? 'border-brand bg-brand-soft' : 'border-line']" @dragover.prevent="arrastrando = true" @dragleave="arrastrando = false" @drop.prevent="alSoltar">
          <ImageUp class="size-6 text-brand-text" aria-hidden="true" />
          <span class="font-semibold text-ink">Elige una imagen o arrástrala aquí</span>
          <span class="text-xs text-ink-muted">PNG, JPG o WebP, máximo {{ MAX_MB }} MB.</span>
          <input :id="id" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" data-testid="archivo-imagen" @change="recibir($event.target.files?.[0])" />
        </label>
      </template>
      <template v-else>
        <label :for="id" class="sr-only">Enlace de la imagen</label>
        <input :id="id" v-model="modelo.url" type="url" class="field" maxlength="500" placeholder="https://…/portada.jpg" data-testid="url-imagen" />
        <p class="text-xs text-ink-muted">Debe empezar con https://. Si la dejas vacía se usa una ilustración por defecto.</p>
      </template>

      <p v-if="errorLocal || error" role="alert" data-testid="error-imagen" class="text-xs font-semibold text-danger dark:text-rose-300">{{ errorLocal || error }}</p>

      <div v-if="previa" class="flex items-start gap-3">
        <img v-if="!fallaEnlace" :src="previa" alt="Vista previa de la portada" data-testid="previa-imagen" class="max-h-40 max-w-full rounded-xl border border-line object-cover" @error="fallaEnlace = true" />
        <p v-else role="alert" class="text-xs font-semibold text-danger dark:text-rose-300">No pudimos cargar esa imagen.</p>
        <button v-if="enModoArchivo && modelo.archivo" type="button" class="btn-ghost px-3 py-1.5 text-xs" @click="quitar"><Trash2 class="size-4" aria-hidden="true" /> Quitar</button>
      </div>
    </div>
  </div>
</template>
