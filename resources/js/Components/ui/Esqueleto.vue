<script setup>
import { useAttrs } from 'vue';
import { useEsMovil } from '../../composables/useDispositivo';

/**
 * Estado de carga: siluetas con brillo (con el texto para lectores de pantalla). En escritorio solo donde se pide con
 * `siempre` (cartelera, boletos, panel); en el resto se mantiene el texto.
 */
defineOptions({ inheritAttrs: false });
defineProps({
  texto: { type: String, required: true },
  tipo: { type: String, default: 'lista', validator: (v) => ['lista', 'tarjetas', 'detalle', 'mapa', 'panel'].includes(v) },
  siempre: { type: Boolean, default: false },
});
const atributos = useAttrs();
const esMovil = useEsMovil();
</script>

<template>
  <p v-if="!esMovil && !siempre" role="status" v-bind="atributos">{{ texto }}</p>
  <div v-else role="status" class="w-full py-2" :class="esMovil ? 'px-4' : ''" data-testid="esqueleto">
    <span class="sr-only">{{ texto }}</span>
    <div class="esqueleto space-y-3" aria-hidden="true">
      <template v-if="tipo === 'lista'">
        <div v-for="n in 5" :key="n" class="flex items-center gap-3 rounded-2xl bg-surface p-3">
          <span class="size-11 shrink-0 rounded-full bg-surface-low brillo" />
          <span class="flex-1 space-y-2"><span class="block h-3.5 w-2/3 rounded bg-surface-low brillo" /><span class="block h-3 w-1/2 rounded bg-surface-low brillo" /></span>
        </div>
      </template>
      <div v-else-if="tipo === 'tarjetas'" class="grid gap-3" :class="esMovil ? '' : 'grid-cols-2 lg:grid-cols-3'">
        <div v-for="n in 3" :key="n" class="space-y-3 rounded-2xl bg-surface p-4"><div class="h-28 rounded-xl bg-surface-low brillo" /><div class="h-4 w-3/4 rounded bg-surface-low brillo" /><div class="h-3 w-1/2 rounded bg-surface-low brillo" /></div>
      </div>
      <template v-else-if="tipo === 'panel'">
        <div class="h-32 rounded-2xl bg-surface-low brillo" />
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4"><div v-for="n in 4" :key="n" class="space-y-2 rounded-2xl bg-surface p-4"><div class="h-3 w-1/2 rounded bg-surface-low brillo" /><div class="h-6 w-3/4 rounded bg-surface-low brillo" /></div></div>
        <div class="h-48 rounded-2xl bg-surface-low brillo" />
      </template>
      <template v-else-if="tipo === 'mapa'">
        <div class="h-5 w-1/2 rounded bg-surface-low brillo" /><div class="grid grid-cols-7 gap-2 rounded-2xl bg-surface p-4"><span v-for="n in 42" :key="n" class="aspect-square rounded-md bg-surface-low brillo" /></div>
      </template>
      <template v-else>
        <div class="h-40 rounded-2xl bg-surface-low brillo" /><div class="h-5 w-2/3 rounded bg-surface-low brillo" /><div class="grid grid-cols-2 gap-3"><div class="h-20 rounded-2xl bg-surface" /><div class="h-20 rounded-2xl bg-surface" /></div><div class="h-32 rounded-2xl bg-surface" />
      </template>
    </div>
  </div>
</template>
