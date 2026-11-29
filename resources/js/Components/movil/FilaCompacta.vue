<script setup>
import { ChevronRight, MoreHorizontal } from 'lucide-vue-next';

/** Fila de lista nativa: avatar/icono, título, subtítulo de una línea, insignias y menú «⋯» o «›». Sin botones anidados. */
defineProps({
  titulo: { type: String, required: true },
  subtitulo: { type: String, default: '' },
  /** Texto del que sale la inicial del avatar (si no hay icono ni imagen). */
  avatar: { type: String, default: '' },
  icono: { type: [Object, Function], default: null },
  imagen: { type: String, default: '' },
  tono: { type: String, default: 'brand', validator: (v) => ['brand', 'ok', 'warn', 'danger', 'neutral'].includes(v) },
  /** La fila entera responde al toque. */
  pulsable: { type: Boolean, default: false },
  /** Muestra el botón «⋯». */
  menu: { type: Boolean, default: false },
});
const emit = defineEmits(['abrir', 'menu']);

const TONOS = {
  brand: 'bg-brand-soft text-brand-text',
  ok: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
  warn: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
  danger: 'bg-danger-soft text-danger dark:text-rose-200',
  neutral: 'bg-surface-low text-ink-muted',
};
</script>

<template>
  <div class="flex min-w-0 items-center gap-1" data-testid="fila-compacta">
    <component
      :is="pulsable ? 'button' : 'div'"
      :type="pulsable ? 'button' : undefined"
      class="flex min-h-16 min-w-0 flex-1 items-center gap-3 py-2.5 pl-4 text-left"
      :class="[pulsable ? 'cursor-pointer active:bg-surface-low' : '', menu ? 'pr-1' : 'pr-4']"
      data-testid="fila-principal"
      @click="pulsable && emit('abrir')"
    >
      <img v-if="imagen" :src="imagen" alt="" loading="lazy" class="size-11 shrink-0 rounded-full bg-surface-low object-cover" />
      <span v-else class="flex size-11 shrink-0 items-center justify-center rounded-full text-base font-bold" :class="TONOS[tono]" aria-hidden="true">
        <component :is="icono" v-if="icono" class="size-5" />
        <template v-else>{{ (avatar || titulo).trim().charAt(0).toUpperCase() }}</template>
      </span>
      <span class="min-w-0 flex-1">
        <span class="block truncate text-sm font-bold text-ink">{{ titulo }}</span>
        <span v-if="subtitulo" class="block truncate text-xs text-ink-muted">{{ subtitulo }}</span>
        <span v-if="$slots.pie" class="mt-1.5 block"><slot name="pie" /></span>
        <span v-if="$slots.insignias" class="mt-1 flex flex-wrap items-center gap-1.5"><slot name="insignias" /></span>
      </span>
      <span v-if="$slots.valor" class="shrink-0 text-right text-sm font-bold text-ink"><slot name="valor" /></span>
      <ChevronRight v-if="pulsable && !menu" class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
    </component>
    <button v-if="menu" type="button" data-testid="fila-menu" class="mr-2 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-ink-muted active:bg-surface-low" :aria-label="`Acciones de ${titulo}`" aria-haspopup="dialog" @click="emit('menu')">
      <MoreHorizontal class="size-5" aria-hidden="true" />
    </button>
  </div>
</template>
