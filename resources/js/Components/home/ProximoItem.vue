<script setup>
import { computed } from 'vue';
import { MapPin } from 'lucide-vue-next';
import { formatFechaCorta, formatFechaHora, formatMxn } from '../../utils/format';

/** Fila de «Próximos eventos»: insignia de fecha, título, recinto y precio de entrada. */
const props = defineProps({ evento: { type: Object, required: true } });

const fecha = computed(() => formatFechaCorta(props.evento.fecha_hora));
const lugar = computed(() => [props.evento.teatro_nombre, props.evento.teatro_ciudad].filter(Boolean).join(', '));
</script>

<template>
  <router-link
    :to="{ name: 'EventoLanding', params: { id: evento.id } }"
    data-testid="proximo-evento"
    class="group flex min-w-0 items-center gap-4 rounded-2xl border border-line bg-surface p-3 transition-colors hover:border-brand/50 hover:bg-brand-soft/40 sm:gap-5 sm:p-4"
  >
    <span v-if="fecha" class="flex size-16 shrink-0 flex-col items-center justify-center rounded-xl bg-brand-soft text-brand-text" aria-hidden="true">
      <span class="text-[11px] font-bold uppercase leading-none">{{ fecha.mes }}</span>
      <span class="mt-0.5 text-2xl font-black leading-none">{{ fecha.dia }}</span>
    </span>
    <span class="min-w-0 flex-1">
      <span class="block truncate text-base font-bold text-ink group-hover:text-brand-text">{{ evento.titulo }}</span>
      <span class="mt-1 flex items-center gap-1.5 truncate text-sm text-ink-muted"><MapPin class="size-3.5 shrink-0" aria-hidden="true" />{{ lugar }}</span>
      <span class="mt-0.5 block text-xs text-ink-muted">{{ formatFechaHora(evento.fecha_hora) }}</span>
    </span>
    <span class="shrink-0 text-right">
      <template v-if="evento.precio_desde">
        <span class="block text-xs text-ink-muted">Desde</span>
        <span class="block text-lg font-extrabold text-ink">{{ formatMxn(evento.precio_desde, { sinCentavos: true }) }}</span>
      </template>
      <span v-else class="text-xs italic text-ink-muted">Precio por confirmar</span>
    </span>
  </router-link>
</template>
