<script setup>
import { ZONA } from '../../utils/zona';
import { computed } from 'vue';
import { Calendar, CircleCheck, DoorOpen, Download, FileText, MapPin, QrCode } from 'lucide-vue-next';
import { useEsMovil } from '../../composables/useDispositivo';
import MoneyText from '../ui/MoneyText.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { formatFechaHora, horaApertura } from '../../utils/format';

/** Orden pagada: evento, recinto, hora de puertas y un botón por boleto para abrir su pase con QR. */
const props = defineProps({ orden: { type: Object, required: true } });
const emit = defineEmits(['abrir']);
const esMovil = useEsMovil();

const lugar = computed(() => [props.orden.evento?.teatro?.nombre, props.orden.evento?.teatro?.ciudad].filter(Boolean).join(', ') || 'Recinto');
const puertas = computed(() => horaApertura(props.orden.evento?.fecha_hora, props.orden.evento?.apertura_puertas_minutos));
const usadoEl = (b) => (b.escaneado_at ? new Date(b.escaneado_at).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'medium', timeStyle: 'short' }) : '');
</script>

<template>
  <article data-testid="orden" class="flex flex-col overflow-hidden rounded-3xl bg-night-0 text-white shadow-lift">
    <div class="relative h-36 shrink-0">
      <img v-if="orden.evento?.imagen_url" :src="orden.evento.imagen_url" alt="" class="absolute inset-0 size-full object-cover opacity-60" />
      <div class="absolute inset-0 bg-gradient-to-t from-night-0 via-night-0/50 to-transparent" />
      <span class="badge absolute right-3 top-3 bg-cta text-white"><CircleCheck class="size-3.5" aria-hidden="true" /> Pago confirmado</span>
      <div class="absolute bottom-3 left-5 right-5">
        <h2 class="line-clamp-1 text-lg font-black leading-tight">{{ orden.evento?.titulo || 'Evento' }}</h2>
        <p v-if="orden.evento?.subtitulo" class="line-clamp-1 text-xs text-indigo-100">{{ orden.evento.subtitulo }}</p>
      </div>
    </div>

    <ul class="flex flex-wrap gap-x-4 gap-y-1 px-5 pt-4 text-xs text-gray-200">
      <li class="inline-flex items-center gap-1"><Calendar class="size-3.5" aria-hidden="true" />{{ formatFechaHora(orden.evento?.fecha_hora) }}</li>
      <li v-if="puertas" class="inline-flex items-center gap-1" data-testid="puertas"><DoorOpen class="size-3.5" aria-hidden="true" />Puertas {{ puertas }} hrs</li>
      <li class="inline-flex items-center gap-1"><MapPin class="size-3.5" aria-hidden="true" />{{ lugar }}</li>
    </ul>

    <div class="relative mx-5 mt-4 h-0 border-t-2 border-dashed border-white/20" aria-hidden="true" />

    <ul class="flex flex-1 flex-col gap-2 p-5">
      <li v-for="boleto in orden.boletos" :key="boleto.numero_control">
        <button
          type="button"
          class="flex w-full items-center justify-between gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-left transition-colors hover:bg-white/10"
          :aria-label="`Ver QR del asiento ${boleto.numero_asiento}, fila ${boleto.fila_palco}`"
          @click="emit('abrir', boleto)"
        >
          <span class="min-w-0">
            <span class="block truncate text-xs font-bold tracking-wide text-indigo-200">{{ boleto.seccion_pasillo }}</span>
            <span class="block text-sm font-bold">Fila {{ boleto.fila_palco }} · Asiento {{ boleto.numero_asiento }}</span>
            <span v-if="boleto.estatus === 'validado' && usadoEl(boleto)" data-testid="validado-en" class="block text-xs text-gray-300">Validado en puerta el {{ usadoEl(boleto) }}</span>
          </span>
          <span class="flex shrink-0 items-center gap-2">
            <StatusBadge dominio="acceso" :valor="boleto.estatus" />
            <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-xs font-bold"><QrCode class="size-4" aria-hidden="true" /> Ver QR</span>
          </span>
        </button>
      </li>
      <li v-if="esMovil" class="flex flex-wrap gap-2 pt-2">
        <a :href="`/api/ventas/${orden.id}/boletos.pdf`" download data-testid="pdf-boletos" class="flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-white/10 px-3 text-xs font-bold"><Download class="size-4" aria-hidden="true" /> Boletos PDF</a>
        <a v-if="orden.prefactura" :href="`/api/ventas/${orden.id}/prefactura.pdf`" download data-testid="pdf-prefactura" class="flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-white/10 px-3 text-xs font-bold"><FileText class="size-4" aria-hidden="true" /> Pre-factura PDF</a>
      </li>
      <li class="mt-auto flex items-center justify-between pt-3 text-xs text-gray-300">
        <span class="font-mono">{{ orden.folio }}</span>
        <span class="font-bold text-white"><MoneyText :valor="orden.monto_total" /></span>
      </li>
    </ul>
  </article>
</template>
