<script setup>
import { LayoutGrid, List } from 'lucide-vue-next';

/** Interruptor Lista | Cuadrícula de 44 px, junto a un buscador. */
defineProps({ modelValue: { type: String, required: true } });
const emit = defineEmits(['update:modelValue']);
const VISTAS = [{ valor: 'lista', etiqueta: 'Vista de lista', icono: List }, { valor: 'cuadricula', etiqueta: 'Vista de cuadrícula', icono: LayoutGrid }];
</script>

<template>
  <div class="flex shrink-0 gap-0.5 rounded-2xl border border-line/70 bg-surface p-0.5" role="radiogroup" aria-label="Vista">
    <button v-for="o in VISTAS" :key="o.valor" type="button" role="radio" :aria-checked="modelValue === o.valor" :aria-label="o.etiqueta" :title="o.etiqueta" :data-testid="`vista-${o.valor}`"
      class="flex size-11 cursor-pointer items-center justify-center rounded-xl" :class="modelValue === o.valor ? 'bg-brand text-white shadow-card' : 'text-ink-muted hover:text-ink'" @click="emit('update:modelValue', o.valor)">
      <component :is="o.icono" class="size-5" aria-hidden="true" />
    </button>
  </div>
</template>
