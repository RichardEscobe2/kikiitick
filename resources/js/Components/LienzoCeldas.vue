<template>
  <div class="overflow-auto border border-line/50 rounded-xl bg-surface-low p-4">
    <div
      class="inline-grid gap-1 select-none touch-none mx-auto"
      :style="{ gridTemplateColumns: `repeat(${columnas}, ${tam}rem)` }"
      role="grid"
      :aria-label="etiqueta"
      :aria-readonly="soloLectura"
      @pointerdown.prevent="alBajar"
      @pointermove="alMover"
      @pointerup="alSoltar"
      @pointercancel="alSoltar"
      @pointerleave="alSoltar"
    >
      <div
        v-for="(c, i) in celdas"
        :key="i"
        :data-i="i"
        role="gridcell"
        :aria-label="titulo(c)"
        :title="titulo(c)"
        :style="{ width: tam + 'rem', height: tam + 'rem', ...estilo(c) }"
        :class="['rounded text-[10px] font-mono font-bold flex items-center justify-center', soloLectura ? '' : 'cursor-crosshair', clases(c)]"
      >{{ texto(c) }}</div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, onBeforeUnmount } from 'vue';

/**
 * Lienzo de celdas cuadradas, genérico y sin lógica de dominio: dibuja `celdas` (arreglo en orden
 * de filas) en una cuadrícula de `columnas` y avisa con `pintar(indice)` por cada celda que el
 * puntero (mouse o dedo) toca mientras se arrastra. Quien lo usa decide qué significa "pintar".
 */
const props = defineProps({
  celdas: { type: Array, required: true },
  columnas: { type: Number, required: true },
  soloLectura: { type: Boolean, default: false },
  tam: { type: Number, default: 2 },               // lado de la celda en rem
  etiqueta: { type: String, default: 'Lienzo' },
  estilo: { type: Function, default: () => ({}) },
  clases: { type: Function, default: () => '' },
  texto: { type: Function, default: () => '' },
  titulo: { type: Function, default: () => '' },
});
const emit = defineEmits(['pintar', 'inicio', 'fin']);

let pintando = false;

const indiceDe = (el) => {
  const nodo = el?.closest?.('[data-i]');
  return nodo ? Number(nodo.dataset.i) : null;
};

const alBajar = (e) => {
  if (props.soloLectura) return;
  pintando = true;
  emit('inicio');
  const i = indiceDe(e.target);
  if (i !== null) emit('pintar', i);
};
const alMover = (e) => {
  if (!pintando) return;
  const i = indiceDe(document.elementFromPoint(e.clientX, e.clientY));
  if (i !== null) emit('pintar', i);
};
const alSoltar = () => {
  if (!pintando) return;
  pintando = false;
  emit('fin');
};

onMounted(() => window.addEventListener('pointerup', alSoltar));
onBeforeUnmount(() => window.removeEventListener('pointerup', alSoltar));
</script>
