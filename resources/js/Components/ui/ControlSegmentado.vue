<script setup>
/**
 * Selector de 2 a 4 opciones fijas a todo el ancho, en columnas iguales y sin desplazamiento horizontal.
 * `rol="tablist"` enlaza cada opción con su panel (`tab-<valor>` / `panel-<valor>`); `radiogroup` es un filtro.
 */
defineProps({
  modelValue: { type: String, default: '' },
  /** [{ valor, etiqueta }] */
  opciones: { type: Array, required: true, validator: (v) => v.length >= 2 && v.length <= 4 },
  etiqueta: { type: String, required: true },
  rol: { type: String, default: 'radiogroup', validator: (v) => ['radiogroup', 'tablist'].includes(v) },
});
const emit = defineEmits(['update:modelValue']);

const COLUMNAS = { 2: 'grid-cols-2', 3: 'grid-cols-3', 4: 'grid-cols-4' };
</script>

<template>
  <div :role="rol" :aria-label="etiqueta" data-testid="segmentado" class="grid h-12 gap-1 rounded-2xl bg-surface-low p-0.5" :class="COLUMNAS[opciones.length]">
    <button
      v-for="o in opciones" :id="rol === 'tablist' ? `tab-${o.valor}` : undefined" :key="o.valor" type="button" :data-segmento="o.valor"
      :role="rol === 'tablist' ? 'tab' : 'radio'"
      :aria-selected="rol === 'tablist' ? modelValue === o.valor : undefined"
      :aria-checked="rol === 'radiogroup' ? modelValue === o.valor : undefined"
      :aria-controls="rol === 'tablist' ? `panel-${o.valor}` : undefined"
      class="h-11 min-w-0 cursor-pointer whitespace-nowrap rounded-xl px-0.5 text-[13px] font-semibold tabular transition-colors"
      :class="modelValue === o.valor ? 'bg-surface text-brand-text shadow-card' : 'text-ink-muted'"
      @click="emit('update:modelValue', o.valor)"
    >{{ o.etiqueta }}</button>
  </div>
</template>
