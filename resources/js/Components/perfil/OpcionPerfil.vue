<script setup>
import { ChevronRight } from 'lucide-vue-next';

/** Fila de «Mi perfil»: icono, título, subtítulo con el estado y «›». Con `to` navega; sin él abre una sección. */
defineProps({
  icono: { type: [Object, Function], required: true },
  titulo: { type: String, required: true },
  subtitulo: { type: String, default: '' },
  to: { type: String, default: '' },
});
</script>

<template>
  <component :is="to ? 'router-link' : 'button'" v-bind="to ? { to } : { type: 'button', 'aria-haspopup': 'dialog' }"
    class="flex min-h-[52px] w-full cursor-pointer items-center gap-3 px-4 py-2.5 text-left hover:bg-surface-low active:bg-surface-low">
    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand-text" aria-hidden="true"><component :is="icono" class="size-5" /></span>
    <span class="min-w-0 flex-1">
      <span class="block truncate text-sm font-bold text-ink" data-testid="titulo-opcion">{{ titulo }}</span>
      <span v-if="subtitulo" class="line-clamp-2 break-words text-xs text-ink-muted" data-testid="subtitulo-opcion">{{ subtitulo }}</span>
    </span>
    <ChevronRight class="size-5 shrink-0 text-ink-muted" aria-hidden="true" />
  </component>
</template>
