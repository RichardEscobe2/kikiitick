<script setup>
import { computed, onMounted, ref, toRef, watch } from 'vue';
import { AlarmClock, Timer } from 'lucide-vue-next';
import { useCountdown } from '../../composables/useCountdown';

/**
 * Reloj de la reserva de asientos: dígitos `MM:SS` grandes, barra con la fracción de tiempo que queda y tres
 * fases por segundos restantes — normal (> 2 min), ámbar (≤ 2 min) y rojo (≤ 1 min, con icono distinto: el color
 * no es el único aviso). Sin `aria-live` en el reloj (leería cada segundo): un nodo aparte anuncia solo a los
 * 5 min, 2 min, 1 min y 30 s. Con `prefers-reduced-motion` ni pulsa ni anima la barra.
 */
const props = defineProps({
  /** Fecha límite (ms, Date o ISO). */
  hasta: { type: [Number, Date, String], required: true },
  /** Duración total de la reserva en segundos (para la proporción de la barra). */
  total: { type: Number, default: 300 },
  /** Variante de una línea para el banner global. */
  compacto: { type: Boolean, default: false },
  /** Franja delgada del pago en móvil: texto y dígitos en una línea con la barra debajo. */
  delgado: { type: Boolean, default: false },
  etiqueta: { type: String, default: 'Tu reserva expira en' },
});
const emit = defineEmits(['expirado']);

const { restanteSeg, corto } = useCountdown(toRef(props, 'hasta'), { onExpire: () => emit('expirado') });

/** normal | ambar | rojo */
const fase = computed(() => (restanteSeg.value <= 60 ? 'rojo' : restanteSeg.value <= 120 ? 'ambar' : 'normal'));
const fraccion = computed(() => Math.min(100, Math.round((restanteSeg.value / props.total) * 100)));

const CLASES = {
  normal: 'bg-brand-soft text-brand-strong dark:text-indigo-200',
  ambar: 'bg-amber-100 text-amber-950 dark:bg-amber-950 dark:text-amber-100',
  rojo: 'bg-danger-soft text-danger dark:text-rose-200',
};
const BARRA = { normal: 'bg-brand', ambar: 'bg-amber-500', rojo: 'bg-danger' };

const UMBRALES = [[300, '5 minutos'], [120, '2 minutos'], [60, '1 minuto'], [30, '30 segundos']];
const anuncio = ref('');
const anunciar = (texto) => { anuncio.value = `Te quedan ${texto} para pagar.`; };
onMounted(() => {
  const inicial = UMBRALES.filter(([t]) => t >= restanteSeg.value).pop();   // el umbral más cercano por encima
  if (inicial && restanteSeg.value > 0) anunciar(inicial[1]);
});
watch(restanteSeg, (s, previo) => {
  const cruzado = UMBRALES.find(([t]) => previo > t && s <= t);
  if (cruzado && s > 0) anunciar(cruzado[1]);
});
</script>

<template>
  <div class="min-w-0">
    <div
      role="timer"
      aria-label="Tiempo restante de tu reserva"
      data-testid="temporizador-reserva"
      :data-fase="fase"
      class="rounded-2xl"
      :class="[CLASES[fase], compacto ? 'inline-flex items-center gap-2 px-3 py-1.5' : delgado ? 'rounded-xl px-3 py-1.5' : 'px-4 py-3']"
    >
      <div class="flex items-center" :class="compacto ? 'gap-2' : 'gap-3'">
        <component
          :is="fase === 'rojo' ? AlarmClock : Timer"
          class="shrink-0"
          :class="[compacto || delgado ? 'size-4' : 'size-6', fase === 'rojo' ? 'motion-safe:animate-pulse' : '']"
          aria-hidden="true"
        />
        <div class="flex min-w-0 items-baseline gap-2" :class="[compacto ? '' : 'flex-wrap', delgado ? 'flex-1 justify-between' : '']">
          <span class="text-xs font-semibold" :class="compacto ? 'max-sm:sr-only' : ''">{{ etiqueta }}</span>
          <span data-testid="digitos" class="tabular font-black leading-none" :class="compacto || delgado ? 'text-lg' : 'text-2xl sm:text-3xl'">{{ corto }}</span>
        </div>
      </div>
      <div v-if="!compacto" :class="delgado ? 'mt-1 h-1' : 'mt-2 h-1.5'" class="overflow-hidden rounded-full bg-black/10 dark:bg-white/15" aria-hidden="true">
        <div data-testid="barra" class="h-full rounded-full transition-[width] duration-1000 ease-linear motion-reduce:transition-none" :class="BARRA[fase]" :style="{ width: `${fraccion}%` }"></div>
      </div>
    </div>
    <p class="sr-only" role="status" aria-live="polite" data-testid="anuncio">{{ anuncio }}</p>
  </div>
</template>
