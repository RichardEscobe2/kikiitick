<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { Check, Copy } from 'lucide-vue-next';

/** Copia un texto al portapapeles y lo confirma un instante («Copiado»). Si el navegador lo bloquea, no falla en silencio: lo dice. */
const props = defineProps({
  texto: { type: String, required: true },
  /** Qué se copia, para el nombre accesible: «Copiar número de control». */
  etiqueta: { type: String, default: 'texto' },
});

const estado = ref('idle'); // idle | copiado | error
let reloj = null;

async function copiar() {
  try {
    await navigator.clipboard.writeText(props.texto);
    estado.value = 'copiado';
  } catch {
    estado.value = 'error';
  }
  clearTimeout(reloj);
  reloj = setTimeout(() => { estado.value = 'idle'; }, 2000);
}

onBeforeUnmount(() => clearTimeout(reloj));
</script>

<template>
  <button
    type="button"
    class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold text-brand-text transition-colors hover:bg-brand-soft"
    :aria-label="`Copiar ${etiqueta}`"
    @click="copiar"
  >
    <Check v-if="estado === 'copiado'" class="size-3.5" aria-hidden="true" />
    <Copy v-else class="size-3.5" aria-hidden="true" />
    <span role="status">{{ estado === 'copiado' ? 'Copiado' : estado === 'error' ? 'No se pudo copiar' : 'Copiar' }}</span>
  </button>
</template>
