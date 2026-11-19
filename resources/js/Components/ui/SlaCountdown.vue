<script setup>
import { computed, toRef } from 'vue';
import { Clock } from 'lucide-vue-next';
import { useCountdown } from '../../composables/useCountdown';

const props = defineProps({
  /** Fecha límite: Date, ISO o marca de tiempo en ms. */
  hasta: { type: [Date, String, Number], required: true },
  etiqueta: { type: String, default: '' },
  /** 'corto' = mm:ss · 'largo' = "3 h 42 min" */
  formato: { type: String, default: 'corto', validator: (v) => ['corto', 'largo'].includes(v) },
  umbralUrgenteSeg: { type: Number, default: 60 },
});

const emit = defineEmits(['expirado']);

const { corto, largo, urgente, expirado } = useCountdown(toRef(props, 'hasta'), {
  umbralUrgenteSeg: props.umbralUrgenteSeg,
  onExpire: () => emit('expirado'),
});

const texto = computed(() => (props.formato === 'largo' ? largo.value : corto.value));
</script>

<template>
  <div
    role="timer"
    :aria-label="`${etiqueta} ${texto}`.trim()"
    :data-urgente="String(urgente)"
    class="inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-bold tabular"
    :class="urgente || expirado ? 'bg-danger-soft text-danger dark:text-rose-200' : 'bg-brand-soft text-brand-strong dark:text-indigo-200'"
  >
    <Clock class="size-4" aria-hidden="true" />
    <span v-if="etiqueta" class="font-medium">{{ etiqueta }}</span>
    <span>{{ texto }}</span>
  </div>
</template>
