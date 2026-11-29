<script setup>
import { computed } from 'vue';

/** Barra fina de avance (0–100). */
const props = defineProps({
  valor: { type: [Number, String], default: 0 },
  etiqueta: { type: String, required: true },
});
const ancho = computed(() => Math.min(100, Math.max(0, Number(props.valor) || 0)));
</script>

<template>
  <span class="block h-1.5 w-full overflow-hidden rounded-full bg-surface-low" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="ancho" :aria-label="etiqueta">
    <span class="block h-full rounded-full bg-brand" :style="{ width: `${ancho}%` }"></span>
  </span>
</template>
