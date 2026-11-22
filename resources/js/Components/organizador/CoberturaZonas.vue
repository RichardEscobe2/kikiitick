<script setup>
import { computed } from 'vue';
import { CircleCheck } from 'lucide-vue-next';

/** Avance hacia la publicación: toda butaca debe tener zona con tarifa (la publicación igualmente lo valida en el servidor). */
const props = defineProps({ total: { type: Number, required: true }, asignadas: { type: Number, required: true } });
const pendientes = computed(() => props.total - props.asignadas);
const pct = computed(() => (props.total ? Math.round((props.asignadas / props.total) * 100) : 0));
</script>

<template>
  <div class="card sticky top-16 z-10 space-y-2 p-4" data-testid="cobertura">
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
      <p v-if="pendientes === 0 && total" class="flex items-center gap-1.5 font-bold text-cta dark:text-emerald-300"><CircleCheck class="size-4" aria-hidden="true" /> Todas las butacas tienen zona</p>
      <p v-else class="font-bold text-ink" data-testid="cobertura-texto">{{ asignadas }} de {{ total }} asignadas · {{ pendientes }} pendientes</p>
      <span class="tabular text-xs text-ink-muted">{{ pct }} %</span>
    </div>
    <div role="progressbar" aria-label="Butacas asignadas a una zona" :aria-valuenow="asignadas" aria-valuemin="0" :aria-valuemax="total" class="h-2 overflow-hidden rounded-full bg-surface-low">
      <div class="h-full rounded-full bg-cta transition-[width]" :style="{ width: pct + '%' }" />
    </div>
  </div>
</template>
