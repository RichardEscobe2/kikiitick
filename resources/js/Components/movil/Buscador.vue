<script setup>
import { Search, X } from 'lucide-vue-next';

/** Búsqueda instantánea: filtra mientras se escribe. */
defineProps({
  modelValue: { type: String, default: '' },
  etiqueta: { type: String, required: true },
  id: { type: String, default: 'buscador-movil' },
});
const emit = defineEmits(['update:modelValue']);
</script>

<template>
  <div role="search" class="relative">
    <label :for="id" class="sr-only">{{ etiqueta }}</label>
    <Search class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-ink-muted" aria-hidden="true" />
    <input
      :id="id"
      :value="modelValue"
      type="text"
      inputmode="search"
      enterkeyhint="search"
      autocomplete="off"
      maxlength="100"
      :placeholder="etiqueta"
      data-testid="buscador"
      :data-con-texto="Boolean(modelValue)"
      class="h-12 w-full rounded-full border border-line/60 bg-surface pl-11 text-ink shadow-card placeholder:text-ink-muted focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/30"
      :class="modelValue ? 'pr-12' : 'pr-3'"
      @input="emit('update:modelValue', $event.target.value)"
      @keydown.enter="$event.target.blur()"
    />
    <button v-if="modelValue" type="button" aria-label="Borrar búsqueda" class="absolute right-1 top-1/2 flex size-11 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-ink-muted" @click="emit('update:modelValue', '')">
      <X class="size-5" aria-hidden="true" />
    </button>
  </div>
</template>
