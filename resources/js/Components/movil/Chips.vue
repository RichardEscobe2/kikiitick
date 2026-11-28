<script setup>
/** Filtro principal en píldoras deslizables. `opciones`: [{ valor, etiqueta }]. */
defineProps({
  modelValue: { type: [String, Number], default: '' },
  opciones: { type: Array, required: true },
  etiqueta: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);
</script>

<template>
  <div role="radiogroup" :aria-label="etiqueta" class="sin-barra -mx-4 flex gap-2 overflow-x-auto px-4 py-0.5" data-testid="chips">
    <button
      v-for="o in opciones"
      :key="o.valor"
      type="button"
      role="radio"
      :aria-checked="modelValue === o.valor"
      :data-chip="o.valor"
      class="min-h-11 shrink-0 cursor-pointer whitespace-nowrap rounded-full px-4 text-sm font-semibold transition-colors"
      :class="modelValue === o.valor ? 'bg-brand text-white' : 'bg-surface text-ink ring-1 ring-inset ring-line/70'"
      @click="emit('update:modelValue', o.valor)"
    >{{ o.etiqueta }}</button>
  </div>
</template>
