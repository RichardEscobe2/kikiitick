<script setup>
import { computed } from 'vue';

const props = defineProps({
  etiqueta: { type: String, required: true },
  valor: { type: [String, Number], default: '' },
  ayuda: { type: String, default: '' },
  /** Variación porcentual respecto a la referencia; null = no se muestra. */
  delta: { type: Number, default: null },
  deltaEtiqueta: { type: String, default: '' },
  icono: { type: [Object, Function], default: null },
  tono: { type: String, default: 'neutral', validator: (v) => ['neutral', 'brand', 'ok', 'warn', 'danger'].includes(v) },
  cargando: { type: Boolean, default: false },
  /** 1 o 2 columnas dentro del BentoGrid */
  ancho: { type: Number, default: 1 },
});

const deltaTexto = computed(() => (props.delta > 0 ? `+${props.delta} %` : `${props.delta} %`));
const deltaLectura = computed(() => {
  if (props.delta === 0) return 'Sin cambio';

  return `${props.delta > 0 ? 'Aumentó' : 'Disminuyó'} ${Math.abs(props.delta)} %`;
});
</script>

<template>
  <article
    class="card flex min-w-0 flex-col gap-2 p-5"
    :class="ancho === 2 ? 'min-[480px]:col-span-2' : ''"
    :aria-label="etiqueta"
    :aria-busy="cargando ? 'true' : undefined"
  >
    <div class="flex items-center justify-between gap-2">
      <h3 class="min-w-0 break-words text-sm font-semibold text-ink-muted">{{ etiqueta }}</h3>
      <component
        :is="icono"
        v-if="icono"
        class="size-5"
        :class="{ 'text-brand-text': tono === 'brand', 'text-cta-accent': tono === 'ok', 'text-amber-600': tono === 'warn', 'text-danger': tono === 'danger', 'text-ink-muted': tono === 'neutral' }"
        aria-hidden="true"
      />
    </div>

    <div v-if="cargando" class="h-8 w-2/3 animate-pulse rounded-lg bg-surface-low" aria-hidden="true" />
    <template v-else>
      <p class="tabular break-words text-xl font-extrabold tracking-tight text-ink sm:text-2xl" :title="String(valor)">{{ valor }}</p>
      <p v-if="delta !== null" class="text-xs font-semibold" :class="delta > 0 ? 'text-cta dark:text-emerald-300' : delta < 0 ? 'text-danger dark:text-rose-300' : 'text-ink-muted'">
        <span aria-hidden="true">{{ deltaTexto }}</span>
        <span class="sr-only">{{ deltaLectura }}</span>
        <span v-if="deltaEtiqueta" class="font-normal text-ink-muted"> {{ deltaEtiqueta }}</span>
      </p>
      <p v-if="ayuda" class="text-xs text-ink-muted">{{ ayuda }}</p>
    </template>
  </article>
</template>
