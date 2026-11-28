<script setup>
import { Inbox } from 'lucide-vue-next';
import { useEsMovil } from '../../composables/useDispositivo';

const esMovil = useEsMovil();
defineProps({
  titulo: { type: String, required: true },
  descripcion: { type: String, default: '' },
  icono: { type: [Object, Function], default: null },
});
</script>

<template>
  <div class="mx-auto flex max-w-md flex-col items-center gap-3 px-4 py-14 text-center">
    <span v-if="icono || esMovil" class="flex size-14 items-center justify-center rounded-full bg-brand-soft text-brand-strong dark:text-indigo-200">
      <component :is="icono || Inbox" class="size-7" aria-hidden="true" />
    </span>
    <h3 class="text-lg font-bold text-ink">{{ titulo }}</h3>
    <p v-if="descripcion" class="text-sm leading-relaxed text-ink-muted">{{ descripcion }}</p>
    <div v-if="$slots.acciones" class="mt-2 flex flex-wrap justify-center gap-3"><slot name="acciones" /></div>
  </div>
</template>
