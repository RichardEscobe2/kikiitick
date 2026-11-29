<script setup>
import { Plus } from 'lucide-vue-next';

/** Acción primaria de una lista en móvil: botón «+» fijo sobre la barra inferior. */
defineProps({ etiqueta: { type: String, required: true } });
defineEmits(['click']);
</script>

<template>
  <button type="button" data-testid="boton-flotante" class="btn-primary fixed bottom-[calc(4.75rem+env(safe-area-inset-bottom))] right-4 z-30 h-14 gap-2 rounded-full px-5 text-sm shadow-pop" @click="$emit('click')">
    <Plus class="size-5" aria-hidden="true" /> {{ etiqueta }}
  </button>
</template>
