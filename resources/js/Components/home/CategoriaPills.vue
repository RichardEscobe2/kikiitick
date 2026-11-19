<script setup>
import { Baby, LayoutGrid, Mic, Music, PartyPopper, Presentation, Ticket, Trophy, Drama } from 'lucide-vue-next';

/** Barra horizontal de categorías con ícono. `v-model` = valor de la categoría ('' = todos los eventos). */
defineProps({
  /** [{ valor, etiqueta }] con al menos un evento. */
  categorias: { type: Array, default: () => [] },
  modelValue: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);

const ICONOS = { Concierto: Music, Teatro: Drama, Deportes: Trophy, Conferencia: Presentation, StandUp: Mic, Festival: PartyPopper, Infantil: Baby };
</script>

<template>
  <div class="flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]" role="group" aria-label="Categorías">
    <button
      type="button"
      :aria-pressed="modelValue === ''"
      class="pill"
      :class="modelValue === '' ? 'pill-activa' : 'pill-inactiva'"
      @click="emit('update:modelValue', '')"
    >
      <LayoutGrid class="size-4" aria-hidden="true" />
      Todos los eventos
    </button>
    <button
      v-for="c in categorias"
      :key="c.valor"
      type="button"
      :aria-pressed="modelValue === c.valor"
      class="pill"
      :class="modelValue === c.valor ? 'pill-activa' : 'pill-inactiva'"
      @click="emit('update:modelValue', c.valor)"
    >
      <component :is="ICONOS[c.valor] ?? Ticket" class="size-4" aria-hidden="true" />
      {{ c.etiqueta }}
    </button>
  </div>
</template>

<style scoped>
.pill { display: inline-flex; flex-shrink: 0; align-items: center; gap: 0.5rem; border-radius: 9999px; padding: 0.5rem 1rem; font-size: 0.875rem; font-weight: 600; transition: background-color 0.15s, color 0.15s; cursor: pointer; }
.pill-activa { background: var(--color-brand); color: #fff; }
.pill-inactiva { background: var(--color-surface); color: var(--color-ink); box-shadow: inset 0 0 0 1px var(--color-line); }
.pill-inactiva:hover { background: var(--color-brand-soft); color: var(--color-brand-text); }
</style>
