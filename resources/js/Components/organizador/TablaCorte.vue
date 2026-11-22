<script setup>
import { Store } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';
import FilaCajero from './FilaCajero.vue';

/** Una taquilla del día con sus cajeros (cada uno con su captura y su corte) y los subtotales de la caja. */
defineProps({
  taquilla: { type: Object, required: true },
  contados: { type: Object, required: true },
  notas: { type: Object, required: true },
  errores: { type: Object, required: true },
  diferencia: { type: Function, required: true },
  trabajando: { type: Boolean, default: false },
});
const emit = defineEmits(['cerrar']);
const clave = (t, c) => `${t.taquilla_id}:${c.vendedor_id}`;
</script>

<template>
  <section class="card min-w-0 p-5" :aria-label="`Taquilla ${taquilla.nombre}`" data-testid="taquilla-corte">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
      <h2 class="flex items-center gap-2 font-bold text-ink"><Store class="size-5 text-brand-text" aria-hidden="true" /> {{ taquilla.nombre }} <span class="text-sm font-normal text-ink-muted">· {{ taquilla.recinto }}</span></h2>
      <p class="text-sm text-ink-muted">Total de la caja: <MoneyText :valor="taquilla.totales.total" class="font-bold text-ink" /> · efectivo <MoneyText :valor="taquilla.totales.efectivo" /></p>
    </header>
    <ul class="divide-y divide-line/50">
      <FilaCajero v-for="c in taquilla.cajeros" :key="c.vendedor_id" v-model:contado="contados[clave(taquilla, c)]" v-model:notas="notas[clave(taquilla, c)]" :cajero="c" :diferencia="diferencia(taquilla, c)" :error="errores[clave(taquilla, c)] ?? ''" :trabajando="trabajando" @cerrar="emit('cerrar', taquilla, c)" />
    </ul>
  </section>
</template>
