<script setup>
import { computed } from 'vue';
import { Building2, Calendar, DoorOpen } from 'lucide-vue-next';
import { formatFechaHora, horaApertura } from '../../utils/format';

/**
 * Tarjeta del evento de una orden: imagen, título, subtítulo, recinto con ciudad, fecha y hora de puertas.
 * La usan checkout, confirmación y ficha OXXO para que el comprador vea siempre el mismo resumen.
 */
const props = defineProps({
  /** { titulo, subtitulo?, imagen_url?, fecha_hora, apertura_puertas_minutos?, teatro?: { nombre, ciudad? } } */
  evento: { type: Object, default: null },
  /** Recinto aparte (el mapa del evento lo entrega fuera de `evento`). */
  teatro: { type: Object, default: null },
});

const recinto = computed(() => props.teatro ?? props.evento?.teatro ?? null);
const lugar = computed(() => [recinto.value?.nombre, recinto.value?.ciudad].filter(Boolean).join(', '));
const puertas = computed(() => horaApertura(props.evento?.fecha_hora, props.evento?.apertura_puertas_minutos));
</script>

<template>
  <div v-if="evento" data-testid="evento-resumen" class="flex gap-4">
    <img v-if="evento.imagen_url" :src="evento.imagen_url" alt="" class="size-20 shrink-0 rounded-xl bg-brand-soft object-cover" @error="$event.target.style.display = 'none'" />
    <div class="min-w-0">
      <h2 class="text-base font-black leading-tight text-ink">{{ evento.titulo }}</h2>
      <p v-if="evento.subtitulo" class="text-sm text-ink-muted">{{ evento.subtitulo }}</p>
      <ul class="mt-1.5 space-y-0.5 text-xs text-ink-muted">
        <li v-if="lugar" class="flex items-center gap-1.5"><Building2 class="size-3.5 shrink-0" aria-hidden="true" />{{ lugar }}</li>
        <li class="flex items-center gap-1.5"><Calendar class="size-3.5 shrink-0" aria-hidden="true" />{{ formatFechaHora(evento.fecha_hora) }}</li>
        <li v-if="puertas" data-testid="puertas" class="flex items-center gap-1.5"><DoorOpen class="size-3.5 shrink-0" aria-hidden="true" />Puertas a las {{ puertas }} hrs</li>
      </ul>
    </div>
  </div>
</template>
