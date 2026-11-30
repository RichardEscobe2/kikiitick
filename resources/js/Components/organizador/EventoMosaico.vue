<script setup>
import { ZONA } from '../../utils/zona';
import { computed } from 'vue';
import BarraProgreso from '../ui/BarraProgreso.vue';
import StatusBadge from '../ui/StatusBadge.vue';

/** Tarjeta de la cuadrícula móvil (2 columnas): portada, estado, título, fecha y ocupación. Toda la tarjeta abre las acciones. */
const props = defineProps({ evento: { type: Object, required: true } });
defineEmits(['abrir']);

const fecha = computed(() => new Date(props.evento.fecha_hora).toLocaleDateString('es-MX', { timeZone: ZONA, day: 'numeric', month: 'short', year: 'numeric' }));
const total = computed(() => props.evento.resumen?.butacas ?? 0);
// Butacas reservadas o vendidas: las mismas que impiden eliminar el evento.
const ocupadas = computed(() => props.evento.resumen?.butacas_comprometidas ?? 0);
</script>

<template>
  <button type="button" data-testid="mosaico" aria-haspopup="dialog" :aria-label="`Acciones de ${evento.titulo}`" class="flex h-full w-full min-w-0 cursor-pointer flex-col text-left" @click="$emit('abrir')">
    <span class="relative block aspect-[4/3] w-full shrink-0 overflow-hidden bg-surface-low">
      <img v-if="evento.imagen_url" :src="evento.imagen_url" alt="" loading="lazy" class="absolute inset-0 size-full object-cover" @error="$event.target.style.display = 'none'" />
      <span class="absolute left-2 top-2 max-w-[calc(100%-1rem)] rounded-full bg-surface shadow-card"><StatusBadge dominio="evento" :valor="evento.estatus" /></span>
    </span>
    <span class="flex w-full min-w-0 flex-1 flex-col gap-1 p-3">
      <span class="line-clamp-2 break-words text-sm font-bold leading-snug text-ink" :title="evento.titulo">{{ evento.titulo }}</span>
      <span class="text-xs text-ink-muted">{{ fecha }}</span>
      <span class="mt-auto block pt-1">
        <span class="mb-1 block truncate text-[11px] font-semibold text-ink-muted" data-testid="ocupacion">{{ total ? `${ocupadas} de ${total} ocupadas` : 'Sin butacas' }}</span>
        <BarraProgreso :valor="total ? (ocupadas / total) * 100 : 0" :etiqueta="`Ocupación de ${evento.titulo}`" />
      </span>
      <span v-if="evento.resumen?.butacas_sin_zona" class="badge-warn self-start">{{ evento.resumen.butacas_sin_zona }} sin zona</span>
    </span>
  </button>
</template>
