<script setup>
import { computed } from 'vue';
import { Check } from 'lucide-vue-next';

const props = defineProps({
  /** [{ clave, label }] en orden */
  pasos: { type: Array, required: true },
  /** clave del paso actual */
  actual: { type: String, required: true },
  /** En un panel angosto: por debajo de 1024 px solo se rotula el paso actual. */
  compacto: { type: Boolean, default: false },
  /** Franja delgada: todos los rótulos visibles y círculos pequeños (rótulos cortos). */
  denso: { type: Boolean, default: false },
});

const indiceActual = computed(() => props.pasos.findIndex((p) => p.clave === props.actual));

const estadoDe = (i) => {
  if (indiceActual.value < 0) return 'pendiente';
  if (i < indiceActual.value) return 'completado';

  return i === indiceActual.value ? 'actual' : 'pendiente';
};
</script>

<template>
  <ol aria-label="Progreso" class="flex w-full items-center gap-2">
    <li
      v-for="(paso, i) in pasos"
      :key="paso.clave"
      :data-estado="estadoDe(i)"
      :aria-current="estadoDe(i) === 'actual' ? 'step' : undefined"
      :class="denso ? (i < pasos.length - 1 ? 'flex-1' : 'flex-none') : estadoDe(i) === 'actual' ? 'flex-1' : compacto ? 'max-lg:flex-none lg:flex-1' : 'max-sm:flex-none sm:flex-1'"
      class="flex min-w-0 items-center gap-2"
    >
      <span
        class="flex shrink-0 items-center justify-center rounded-full font-bold"
        :class="[denso ? 'size-6 text-xs' : 'size-8 text-sm', {
          'bg-cta text-white': estadoDe(i) === 'completado',
          'bg-brand text-white ring-4 ring-brand-soft': estadoDe(i) === 'actual',
          'bg-surface-low text-ink-muted ring-1 ring-line': estadoDe(i) === 'pendiente',
        }]"
      >
        <Check v-if="estadoDe(i) === 'completado'" class="size-4" aria-hidden="true" />
        <span v-else aria-hidden="true">{{ i + 1 }}</span>
      </span>
      <span
        class="min-w-0 truncate text-sm"
        :class="[estadoDe(i) === 'pendiente' ? 'text-ink-muted' : 'font-semibold text-ink', denso || estadoDe(i) === 'actual' ? '' : compacto ? 'max-lg:sr-only' : 'max-sm:sr-only', denso ? 'text-xs' : '']"
      >
        {{ paso.label }}
      </span>
      <span v-if="estadoDe(i) === 'completado'" class="sr-only">(completado)</span>
      <span v-else-if="estadoDe(i) === 'actual'" class="sr-only">(paso actual)</span>
      <span v-if="i < pasos.length - 1" :class="denso ? 'block' : 'hidden sm:block'" class="mx-1 h-px flex-1 bg-line" aria-hidden="true" />
    </li>
  </ol>
</template>
