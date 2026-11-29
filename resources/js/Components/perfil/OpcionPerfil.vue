<script setup>
import { ChevronRight } from 'lucide-vue-next';

/** Fila táctil de «Mi perfil» (móvil): icono en contenedor de color suave, título, subtítulo con el estado y «›». */
defineProps({
  icono: { type: [Object, Function], required: true },
  titulo: { type: String, required: true },
  subtitulo: { type: String, default: '' },
  to: { type: String, required: true },
  tono: { type: String, default: 'marca' },
});

const TONOS = {
  marca: 'bg-brand-soft text-brand-text',
  ambar: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
  verde: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
  cielo: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
};
</script>

<template>
  <router-link :to="to" class="flex min-h-[56px] w-full items-center gap-3 px-4 py-2.5 text-left active:bg-surface-low">
    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl" :class="TONOS[tono]" aria-hidden="true"><component :is="icono" class="size-5" /></span>
    <span class="min-w-0 flex-1">
      <span class="block truncate text-[15px] font-bold text-ink" data-testid="titulo-opcion">{{ titulo }}</span>
      <span v-if="subtitulo" class="line-clamp-2 break-words text-xs text-ink-muted" data-testid="subtitulo-opcion">{{ subtitulo }}</span>
    </span>
    <ChevronRight class="size-5 shrink-0 text-ink-muted" aria-hidden="true" />
  </router-link>
</template>
